<?php

declare(strict_types=1);

namespace WpTexyla\Tests\Integration;

use PHPUnit\Framework\TestCase;

/**
 * Integrační testy AJAX handlerů náhledu přes skutečné dispatchování
 * WordPressu: vestavěný PHP server nad docrootem instalace a reálné
 * HTTP požadavky na admin-ajax.php. Handlery končí exit a čtou
 * php://input, takže v procesu PHPUnitu je volat nejde; tohle je
 * nejbližší věrná cesta, jakou CI umí.
 *
 * Vyžaduje WP_LOAD_PATH s aktivním wp-texy i wp-texyla, stejně jako
 * PluginIntegrationTest. Bez něj se testy přeskočí.
 */
final class AjaxPreviewIntegrationTest extends TestCase
{
    /** @var resource|null */
    private static $server = null;

    private static int $port = 0;

    private static int $postId = 0;

    private static int $adminId = 0;

    private static int $subscriberId = 0;

    private static mixed $previousSettings = null;

    private static mixed $previousCommentRegistration = null;

    private static string $throwPluginPath = '';

    public static function setUpBeforeClass(): void
    {
        if (!WP_TEXYLA_INTEGRATION_AVAILABLE) {
            self::markTestSkipped('WordPress integration environment is not available.');
        }

        $wpLoad = getenv('WP_LOAD_PATH');
        self::assertIsString($wpLoad);

        self::startServer(dirname($wpLoad));
        self::installThrowPlugin(dirname($wpLoad));

        // Komentáře ve wp-texy jsou opt-in; server je samostatný proces,
        // takže nastavení musí jít přes databázi, ne filtr.
        self::$previousSettings = get_option('wp_texy_settings', null);
        self::$previousCommentRegistration = get_option('comment_registration', null);
        update_option('wp_texy_settings', ['comments' => true]);
        update_option('comment_registration', 0);

        $admins = get_users(['role' => 'administrator', 'number' => 1]);
        self::assertNotEmpty($admins);
        self::$adminId = $admins[0]->ID;

        $subscriber = get_user_by('login', 'wp_texyla_ajax_subscriber');
        self::$subscriberId = $subscriber instanceof \WP_User
            ? $subscriber->ID
            : (int) wp_insert_user([
                'user_login' => 'wp_texyla_ajax_subscriber',
                'user_pass' => wp_generate_password(),
                'user_email' => 'wp-texyla-ajax-subscriber@example.com',
                'role' => 'subscriber',
            ]);
        self::assertGreaterThan(0, self::$subscriberId);

        wp_set_current_user(self::$adminId);
        $postId = wp_insert_post([
            'post_title' => 'WP Texyla AJAX integration',
            'post_content' => '**tučné**',
            'post_status' => 'publish',
            'post_type' => 'post',
            'comment_status' => 'open',
        ], true);
        self::assertIsInt($postId);
        self::$postId = $postId;
        update_post_meta(self::$postId, '_wp_texy', 1);
        wp_set_current_user(0);
    }

    public static function tearDownAfterClass(): void
    {
        if (self::$postId > 0) {
            wp_delete_post(self::$postId, true);
            self::$postId = 0;
        }

        if (self::$previousSettings === null) {
            delete_option('wp_texy_settings');
        } else {
            update_option('wp_texy_settings', self::$previousSettings);
        }

        if (self::$previousCommentRegistration === null) {
            delete_option('comment_registration');
        } else {
            update_option('comment_registration', self::$previousCommentRegistration);
        }

        self::resetRateLimits();
        delete_option('wp_texyla_test_throw');

        if (self::$throwPluginPath !== '' && file_exists(self::$throwPluginPath)) {
            unlink(self::$throwPluginPath);
            self::$throwPluginPath = '';
        }

        if (is_resource(self::$server)) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }
    }

    protected function setUp(): void
    {
        self::resetRateLimits();
        delete_option('wp_texyla_test_throw');
        wp_set_current_user(0);
        unset($_COOKIE[LOGGED_IN_COOKIE]);
    }

    public function testAnonymousCommentPreviewRendersWithGuestPolicy(): void
    {
        $config = wp_texy_config(['post_id' => self::$postId]);
        self::assertSame(16384, $config['guest_source_limit'] ?? null);

        // Klientská konfigurace se zahazuje: i když si host řekne
        // o script, guest politika raw HTML nepustí.
        [$status, $body] = $this->request(
            'wp_texyla_comment_preview',
            [
                'post_id' => (string) self::$postId,
                '_wpnonce' => $this->guestNonce('wp_texyla_comment_preview_' . self::$postId),
            ],
            '**tučné** <script>alert(1)</script>',
            null,
            ['allowedSyntax' => ['script' => true]],
        );

        self::assertSame(200, $status);
        self::assertTrue($body['success'] ?? null);
        self::assertIsString($body['html'] ?? null);
        self::assertStringContainsString('<strong>tučné</strong>', $body['html']);
        self::assertStringNotContainsString('<script>', $body['html']);
    }

    public function testCommentPreviewRejectsTextOverGuestLimit(): void
    {
        [$status, $body] = $this->request(
            'wp_texyla_comment_preview',
            [
                'post_id' => (string) self::$postId,
                '_wpnonce' => $this->guestNonce('wp_texyla_comment_preview_' . self::$postId),
            ],
            str_repeat('a', 16385),
        );

        self::assertSame(413, $status);
        self::assertFalse($body['success'] ?? null);
        self::assertSame('REQUEST_TOO_LARGE', $body['messages']['error'][0]['code'] ?? null);
    }

    public function testCommentPreviewRateLimit(): void
    {
        // Vyčerpané okno hosta z 127.0.0.1, odkud testovací server vidí požadavky.
        set_transient(self::guestRateLimitKey(), 30, 60);

        [$status, $body] = $this->request(
            'wp_texyla_comment_preview',
            [
                'post_id' => (string) self::$postId,
                '_wpnonce' => $this->guestNonce('wp_texyla_comment_preview_' . self::$postId),
            ],
            '**tučné**',
        );

        self::assertSame(429, $status);
        self::assertSame('RATE_LIMITED', $body['messages']['error'][0]['code'] ?? null);
    }

    public function testThrowingSyntaxFilterStillRendersPreview(): void
    {
        update_option('wp_texyla_test_throw', 'syntax');

        [$status, $body] = $this->request(
            'wp_texyla_comment_preview',
            [
                'post_id' => (string) self::$postId,
                '_wpnonce' => $this->guestNonce('wp_texyla_comment_preview_' . self::$postId),
            ],
            '**tučné**',
        );

        self::assertSame(200, $status);
        self::assertTrue($body['success'] ?? null);
        self::assertStringContainsString('<strong>tučné</strong>', $body['html'] ?? '');
    }

    public function testThrowingRateLimitFilterFallsBackToDefault(): void
    {
        set_transient(self::guestRateLimitKey(), 30, 60);
        update_option('wp_texyla_test_throw', 'rate');

        [$status, $body] = $this->request(
            'wp_texyla_comment_preview',
            [
                'post_id' => (string) self::$postId,
                '_wpnonce' => $this->guestNonce('wp_texyla_comment_preview_' . self::$postId),
            ],
            '**tučné**',
        );

        self::assertSame(429, $status);
        self::assertSame('RATE_LIMITED', $body['messages']['error'][0]['code'] ?? null);
    }

    public function testCommentPreviewGetDoesNotConsumeRateLimit(): void
    {
        set_transient(self::guestRateLimitKey(), 29, 60);

        [$status, $body] = $this->request(
            'wp_texyla_comment_preview',
            [
                'post_id' => (string) self::$postId,
                '_wpnonce' => $this->guestNonce('wp_texyla_comment_preview_' . self::$postId),
            ],
            '**tučné**',
            null,
            [],
            'GET',
        );

        self::assertSame(405, $status);
        self::assertSame('METHOD_NOT_ALLOWED', $body['messages']['error'][0]['code'] ?? null);
        self::assertSame(29, (int) get_transient(self::guestRateLimitKey()));
    }

    public function testCommentPreviewRejectsInvalidNonce(): void
    {
        [$status, $body] = $this->request(
            'wp_texyla_comment_preview',
            [
                'post_id' => (string) self::$postId,
                '_wpnonce' => 'neplatny-nonce',
            ],
            '**tučné**',
        );

        self::assertSame(403, $status);
        self::assertSame('FORBIDDEN', $body['messages']['error'][0]['code'] ?? null);
    }

    public function testPostPreviewRequiresEditPermission(): void
    {
        $cookie = $this->authCookie(self::$subscriberId);
        $nonce = $this->userNonce(
            self::$subscriberId,
            $cookie,
            'wp_texyla_preview_' . self::$postId,
        );

        [$status, $body] = $this->request(
            'wp_texyla_preview',
            [
                'post_id' => (string) self::$postId,
                '_wpnonce' => $nonce,
            ],
            '**tučné**',
            $cookie,
        );

        self::assertSame(403, $status);
        self::assertSame('FORBIDDEN', $body['messages']['error'][0]['code'] ?? null);
    }

    public function testAdminCommentPreviewForModerator(): void
    {
        $cookie = $this->authCookie(self::$adminId);
        $nonce = $this->userNonce(self::$adminId, $cookie, 'wp_texyla_admin_comment_preview');

        [$status, $body] = $this->request(
            'wp_texyla_admin_comment_preview',
            ['_wpnonce' => $nonce],
            '**odpověď**',
            $cookie,
        );

        self::assertSame(200, $status);
        self::assertTrue($body['success'] ?? null);
        self::assertIsString($body['html'] ?? null);
        self::assertStringContainsString('<strong>odpověď</strong>', $body['html']);
    }

    public function testAdminCommentPreviewRequiresModerateComments(): void
    {
        $cookie = $this->authCookie(self::$subscriberId);
        $nonce = $this->userNonce(
            self::$subscriberId,
            $cookie,
            'wp_texyla_admin_comment_preview',
        );

        [$status, $body] = $this->request(
            'wp_texyla_admin_comment_preview',
            ['_wpnonce' => $nonce],
            '**odpověď**',
            $cookie,
        );

        self::assertSame(403, $status);
        self::assertSame('FORBIDDEN', $body['messages']['error'][0]['code'] ?? null);
    }

    private static function startServer(string $docroot): void
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        self::assertNotFalse($socket);
        $name = stream_socket_get_name($socket, false);
        fclose($socket);
        self::assertIsString($name);
        self::$port = (int) substr($name, strrpos($name, ':') + 1);

        $process = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:' . self::$port, '-t', $docroot],
            [
                ['pipe', 'r'],
                ['file', '/dev/null', 'w'],
                ['file', '/dev/null', 'w'],
            ],
            $pipes,
        );
        self::assertIsResource($process);
        self::$server = $process;

        $deadline = microtime(true) + 10;

        while (microtime(true) < $deadline) {
            $connection = @fsockopen('127.0.0.1', self::$port, $errno, $errstr, 1);

            if ($connection !== false) {
                fclose($connection);

                return;
            }

            usleep(100_000);
        }

        self::fail('Testovací PHP server nenastartoval.');
    }

    /**
     * Server je samostatný proces, takže padající cizí filtr do něj
     * dostane jen mu-plugin. Zapíná se volbou v databázi a po testech
     * se maže; bez volby nic nedělá.
     */
    private static function installThrowPlugin(string $docroot): void
    {
        $dir = $docroot . '/wp-content/mu-plugins';

        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        self::$throwPluginPath = $dir . '/wp-texyla-test-throw.php';
        file_put_contents(self::$throwPluginPath, <<<'PHP'
            <?php
            add_filter('wp_texy_syntaxes', static function ($registrars) {
                if (get_option('wp_texyla_test_throw') === 'syntax') {
                    throw new RuntimeException('rozbitý filtr syntaxí');
                }
                return $registrars;
            });
            add_filter('wp_texyla_comment_preview_rate_limit', static function ($limit) {
                if (get_option('wp_texyla_test_throw') === 'rate') {
                    throw new RuntimeException('rozbitý filtr rate limitu');
                }
                return $limit;
            });
            PHP);
    }

    private static function guestRateLimitKey(): string
    {
        return 'wp_texyla_preview_' . hash('sha256', '127.0.0.1');
    }

    private static function resetRateLimits(): void
    {
        delete_transient(self::guestRateLimitKey());

        foreach ([self::$adminId, self::$subscriberId] as $userId) {
            if ($userId > 0) {
                delete_transient('wp_texyla_preview_u' . $userId);
            }
        }
    }

    private function guestNonce(string $action): string
    {
        wp_set_current_user(0);
        unset($_COOKIE[LOGGED_IN_COOKIE]);

        return wp_create_nonce($action);
    }

    private function authCookie(int $userId): string
    {
        $expiration = time() + HOUR_IN_SECONDS;
        $token = \WP_Session_Tokens::get_instance($userId)->create($expiration);

        return wp_generate_auth_cookie($userId, $expiration, 'logged_in', $token);
    }

    private function userNonce(int $userId, string $cookie, string $action): string
    {
        // Nonce váže i session token z cookie; bez něj by nonce vytvořený
        // v testovacím procesu v HTTP požadavku neplatil.
        wp_set_current_user($userId);
        $_COOKIE[LOGGED_IN_COOKIE] = $cookie;
        $nonce = wp_create_nonce($action);
        unset($_COOKIE[LOGGED_IN_COOKIE]);
        wp_set_current_user(0);

        return $nonce;
    }

    /**
     * @param array<string, string> $query
     * @param array<string, mixed> $clientConfig
     * @return array{int, array<string, mixed>}
     */
    private function request(
        string $action,
        array $query,
        string $text,
        ?string $cookie = null,
        array $clientConfig = [],
        string $method = 'POST',
    ): array {
        $url = 'http://127.0.0.1:' . self::$port . '/wp-admin/admin-ajax.php?'
            . http_build_query(['action' => $action] + $query);

        $headers = ['Content-Type: application/json; charset=utf-8'];

        if ($cookie !== null) {
            $headers[] = 'Cookie: ' . LOGGED_IN_COOKIE . '=' . $cookie;
        }

        $context = stream_context_create([
            'http' => [
                'method' => $method,
                'header' => implode("\r\n", $headers),
                'content' => json_encode([
                    'version' => 2,
                    'text' => $text,
                    'texyConfig' => (object) $clientConfig,
                ], JSON_THROW_ON_ERROR),
                'ignore_errors' => true,
                'timeout' => 15,
            ],
        ]);

        $raw = file_get_contents($url, false, $context);
        self::assertIsString($raw, 'Požadavek na admin-ajax.php selhal.');

        $statusLine = $http_response_header[0] ?? '';
        self::assertMatchesRegularExpression('/\s(\d{3})\s/', $statusLine);
        preg_match('/\s(\d{3})\s/', $statusLine, $matches);

        $decoded = json_decode($raw, true);
        self::assertIsArray($decoded, 'Odpověď není JSON: ' . $raw);

        return [(int) $matches[1], $decoded];
    }
}
