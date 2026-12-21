<?php

declare(strict_types=1);

namespace Texyla;

use Texy\Texy;
use Texyla\Http\PhpInputStream;
use Texyla\Http\PhpRequestContext;
use Texyla\Http\PhpResponseEmitter;
use Texyla\Http\RequestBodyReader;
use Texyla\Http\RequestContext;
use Texyla\Http\ResponseEmitter;

final class Endpoint
{
    private const CONTRACT_VERSION = 2;

    /**
     * @param array<string, mixed>|null $serverConfig Serverový strop;
     *                                                 null = načíst
     *                                                 z texyla-security.json.
     * @param array<string, string>|null $emoticons Mapa emotikonů;
     *                                               null = načíst
     *                                               z texyla-emoticons.json.
     */
    public function __construct(
        private readonly RequestBodyReader $input = new PhpInputStream(),
        private readonly ResponseEmitter $output = new PhpResponseEmitter(),
        private readonly RequestContext $context = new PhpRequestContext(),
        private ?array $serverConfig = null,
        private ?array $emoticons = null,
    ) {
    }

    public function handle(): void
    {
        $securityConfig = null;

        /** @var array{
         *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
         *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
         * } $messages
         */
        $messages = [
            'error' => [],
            'warning' => [],
        ];

        try {
            $securityConfig = SecurityConfiguration::fromConstants();

            // 1. Kontrola metody.
            if ($this->context->getMethod() !== 'POST') {
                $this->emitError(405, 'METHOD_NOT_ALLOWED', 'Only POST is allowed.', $messages);
                return;
            }

            // 2. Kontrola Content-Type.
            $contentTypes = Config::loadEndpointContentType();
            if ($this->context->getContentType() !== $contentTypes['request']) {
                $this->emitError(415, 'UNSUPPORTED_MEDIA_TYPE', sprintf('Content-Type must be "%s".', $contentTypes['request']), $messages);
                return;
            }

            // 3. Čtení vstupu (omezené).
            $raw = $this->input->read($securityConfig->getMaxRequestSize());

            if (strlen($raw) > $securityConfig->getMaxRequestSize()) {
                $this->emitError(413, 'REQUEST_TOO_LARGE', 'Request body exceeds the allowed size.', $messages);
                return;
            }

            // 4. Parsování requestu. Samostatný limit délky textu není:
            // velikost celého těla hlídá krok 3.
            $request = $this->parseRequest($raw);

            // 5. Renderování (s explicitním serverConfig).
            $html = $this->renderWithMessages(
                $request->text,
                $request->texyConfig,
                $this->getServerConfig(),
                $this->getEmoticons(),
                $messages,
            );

            $this->emitSuccess($html, $messages);
        } catch (EndpointException $e) {
            if ($e->hasInternalMessage()) {
                $this->logInternalMessage($e, $securityConfig);
            }

            $this->emitError(400, $e->errorCode, $e->getMessage(), $messages, $e->params);
        } catch (\Throwable $e) {
            $this->logError($e, $securityConfig);

            $this->emitError(500, 'INTERNAL_ERROR', 'An internal error occurred.', $messages);
        }
    }

    /**
     * Vyrenderuje text přes Texy 4 s danou konfigurací.
     *
     * @param array<string, mixed> $texyConfig
     * @param array<string, mixed>|null $serverConfig
     * @param array<string, string>|null $emoticons
     */
    public function render(
        string $text,
        array $texyConfig,
        ?array $serverConfig = null,
        ?array $emoticons = null,
    ): string {
        $messages = ['error' => [], 'warning' => []];
        return $this->renderWithMessages(
            $text,
            $texyConfig,
            $serverConfig ?? $this->getServerConfig(),
            $emoticons ?? $this->getEmoticons(),
            $messages,
        );
    }

    /**
     * @param array<string, mixed> $texyConfig
     * @param array<string, mixed>|null $serverConfig
     * @param array<string, string> $emoticons
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     */
    private function renderWithMessages(
        string $text,
        array $texyConfig,
        ?array $serverConfig,
        array $emoticons,
        array &$messages,
    ): string {
        if (trim($text) === '') {
            return '';
        }

        $texy = new Texy();

        // Explicitní: pokud je strop null, žádný strop.
        // Pokud je [], také žádný strop.
        // Pokud je pole, použije se.
        if ($serverConfig !== null && $serverConfig !== []) {
            $constrained = Config::constrain($texyConfig, $serverConfig);
            $texyConfig = $constrained['config'];
            $messages = $constrained['messages'];
        }

        $applied = Config::apply($texy, $texyConfig);

        // Mapa emotikonů je serverová, ne klientská: nastaví se až po
        // aplikaci klientské konfigurace a klient ji nemůže změnit.
        $texy->config->emoticons = $emoticons;

        foreach ($applied['error'] as $error) {
            $messages['error'][] = $error;
        }
        foreach ($applied['warning'] as $warning) {
            $messages['warning'][] = $warning;
        }

        try {
            return $texy->toHtml($text);
        } catch (\Texy\InvalidInputException $e) {
            throw new EndpointException('TEXY_INVALID_INPUT', 'Invalid input text.', $e->getMessage());
        } catch (\Texy\Exception $e) {
            throw new EndpointException('TEXY_ERROR', 'Text processing failed.', $e->getMessage());
        }
    }

    private function logError(\Throwable $error, ?SecurityConfiguration $securityConfig): void
    {
        if ($securityConfig !== null && !$securityConfig->shouldLogErrors()) {
            return;
        }
        error_log('[TEXYLA][ERROR] ' . $error::class . ': ' . $error->getMessage());
    }

    private function logInternalMessage(EndpointException $e, ?SecurityConfiguration $securityConfig): void
    {
        if ($securityConfig !== null && !$securityConfig->shouldLogErrors()) {
            return;
        }
        error_log('[TEXYLA][ERROR] ' . $e->errorCode . ' (internal): ' . $e->getInternalMessage());
    }

    private function parseRequest(string $raw): EndpointRequest
    {
        if ($raw === '') {
            throw new EndpointException('INVALID_REQUEST', 'Empty request body.', params: ['reason' => 'empty_body']);
        }

        try {
            // Bez asociativního dekódování: JSON pole se nesmí slít
            // s objektem ("[]" není "{}"), kontrakt vyžaduje objekt.
            $decoded = json_decode($raw, false, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new EndpointException('INVALID_JSON', 'Invalid JSON.');
        }

        if (!$decoded instanceof \stdClass) {
            throw new EndpointException('INVALID_REQUEST', 'Request must be a JSON object.', params: ['reason' => 'not_object']);
        }

        $data = get_object_vars($decoded);

        $version = $data['version'] ?? null;
        if ($version !== self::CONTRACT_VERSION) {
            throw new EndpointException('UNSUPPORTED_VERSION', 'Unsupported contract version.');
        }

        if (!array_key_exists('text', $data)) {
            $text = '';
        } elseif (is_string($data['text'])) {
            $text = $data['text'];
        } else {
            throw new EndpointException('INVALID_REQUEST', 'Field "text" must be a string.', params: ['reason' => 'text_not_string']);
        }

        $texyConfigRaw = $data['texyConfig'] ?? null;
        if (!$texyConfigRaw instanceof \stdClass) {
            throw new EndpointException('INVALID_REQUEST', 'Field "texyConfig" must be an object.', params: ['reason' => 'texy_config_not_object']);
        }

        // Kořen je objekt z definice ("texyConfig": {} je prázdná
        // konfigurace); vnořené objekty si identitu objekt/seznam
        // zachovávají pro strukturální validaci.
        /** @var array<string, mixed> $texyConfig */
        $texyConfig = ConfigLoader::objectToArray(get_object_vars($texyConfigRaw));

        return new EndpointRequest($text, $texyConfig);
    }

    /**
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     */
    private function emitSuccess(string $html, array $messages): void
    {
        $status = $messages['error'] === [] ? 200 : 422;
        $this->emit($status, [
            'version' => self::CONTRACT_VERSION,
            'success' => true,
            'html' => $html,
            'messages' => $messages,
        ]);
    }

    /**
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     * @param array<string, int|string> $params
     */
    private function emitError(int $status, string $code, string $message, array $messages, array $params = []): void
    {
        $entry = ['code' => $code, 'message' => $message];

        if ($params !== []) {
            $entry['params'] = $params;
        }

        $messages['error'][] = $entry;
        $this->emit($status, [
            'version' => self::CONTRACT_VERSION,
            'success' => false,
            'html' => null,
            'messages' => $messages,
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function emit(int $status, array $data): void
    {
        $json = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $contentTypes = Config::loadEndpointContentType();
        $this->output->emit(
            $status,
            [
                'Content-Type' => $contentTypes['response'],
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-store',
            ],
            $json,
        );
    }


    /**
     * @return array<string, mixed>
     */
    private function getServerConfig(): array
    {
        if ($this->serverConfig === null) {
            $this->serverConfig = Config::loadServerConfig();
        }
        return $this->serverConfig;
    }

    /**
     * @return array<string, string>
     */
    private function getEmoticons(): array
    {
        if ($this->emoticons === null) {
            $this->emoticons = Config::loadEmoticons();
        }
        return $this->emoticons;
    }

}
