<?php

declare(strict_types=1);

namespace Texyla;

use Texy\Texy;

/**
 * Loading configuration files: the registry of valid syntaxes, the server
 * cap, the emoticon map and the endpoint Content-Type.
 *
 * Internal class. The public interface is the {@see Config} facade.
 *
 * @internal
 */
final class ConfigLoader
{
    /**
     * Cache for loadValidSyntaxKeys().
     *
     * @var list<string>|null
     */
    private static ?array $validSyntaxKeysCache = null;

    /**
     * Cache for loadUrlSchemes().
     *
     * @var array{link: list<string>, image: list<string>}|null
     */
    private static ?array $urlSchemesCache = null;

    /**
     * Cache of loaded security configurations, keyed by path.
     *
     * @var array<string, array<string, mixed>>
     */
    private static array $serverConfigCache = [];

    /**
     * Name of the configuration file looked up in the application directory.
     */
    private const SECURITY_FILE = 'texyla-security.json';

    /**
     * Cache of loaded emoticon maps, keyed by path.
     *
     * @var array<string, array<string, string>>
     */
    private static array $emoticonsCache = [];

    private const EMOTICONS_FILE = 'texyla-emoticons.json';

    /**
     * Cache for loadEndpointContentType().
     *
     * @var array{request: string, response: string}|null
     */
    private static ?array $endpointContentTypeCache = null;

    /**
     * Loads the registry of valid Texy 4 syntaxes.
     *
     * Source: Texyla/config/valid-syntax-keys.json — the single source of
     * truth for PHP and JS/TS. It contains all native Texy 4 syntaxes.
     *
     * @return list<string>
     *
     * @throws \RuntimeException on a loading error or invalid structure
     */
    public static function loadValidSyntaxKeys(): array
    {
        if (self::$validSyntaxKeysCache !== null) {
            return self::$validSyntaxKeysCache;
        }

        $path = __DIR__ . '/../config/valid-syntax-keys.json';
        $raw = @file_get_contents($path);

        if ($raw === false) {
            throw new \RuntimeException(
                sprintf('Nelze načíst registr syntaxí: %s', $path),
            );
        }

        try {
            // Without associative decoding: "{}" and "[]" must not merge.
            $data = json_decode($raw, false, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException(
                sprintf('Neplatný JSON v registru syntaxí: %s', $e->getMessage()),
                0,
                $e,
            );
        }

        if (!is_array($data) || !array_is_list($data)) {
            throw new \RuntimeException('Registr syntaxí musí být pole.');
        }

        $result = [];

        foreach ($data as $i => $key) {
            if (!is_string($key)) {
                throw new \RuntimeException(
                    sprintf('Položka %d v registru syntaxí musí být řetězec.', $i),
                );
            }

            $result[] = $key;
        }

        self::$validSyntaxKeysCache = $result;

        return $result;
    }

    /**
     * Loads the registry of URL schemes a client scheme list may name.
     *
     * Source: Texyla/config/url-schemes.json — the single source of truth
     * for PHP and JS/TS, and the absolute ceiling: a scheme outside the
     * registry never passes, whatever the server cap or the client says.
     *
     * @return array{link: list<string>, image: list<string>}
     *
     * @throws \RuntimeException on a loading error or invalid structure
     */
    public static function loadUrlSchemes(): array
    {
        if (self::$urlSchemesCache !== null) {
            return self::$urlSchemesCache;
        }

        $path = __DIR__ . '/../config/url-schemes.json';
        $raw = @file_get_contents($path);

        if ($raw === false) {
            throw new \RuntimeException(
                sprintf('Nelze načíst registr schémat URL: %s', $path),
            );
        }

        try {
            $data = json_decode($raw, false, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException(
                sprintf('Neplatný JSON v registru schémat URL: %s', $e->getMessage()),
                0,
                $e,
            );
        }

        if (!$data instanceof \stdClass) {
            throw new \RuntimeException('Registr schémat URL musí být objekt.');
        }

        $result = [];

        foreach (['link', 'image'] as $kind) {
            $schemes = $data->$kind ?? null;

            if (!is_array($schemes) || !array_is_list($schemes)) {
                throw new \RuntimeException(
                    sprintf('Registr schémat URL: "%s" musí být seznam řetězců.', $kind),
                );
            }

            $list = [];

            foreach ($schemes as $scheme) {
                if (!is_string($scheme) || $scheme === '') {
                    throw new \RuntimeException(
                        sprintf('Registr schémat URL: "%s" musí být seznam řetězců.', $kind),
                    );
                }

                $list[] = $scheme;
            }

            $result[$kind] = $list;
        }

        self::$urlSchemesCache = $result;

        return $result;
    }

    /**
     * Loads the server cap.
     *
     * Search order:
     *  1. `$configDir/texyla-security.json` (a directory outside the package),
     *  2. `TEXYLA_CONFIG_DIR/texyla-security.json`, if the constant is defined,
     *  3. `Texyla/config/texyla-security.json` (the file shipped with the library).
     *
     * If the file does not exist in the application directory, the shipped
     * one is used. If it exists but is invalid, an exception is thrown: the
     * policy must never silently change into something other than what the
     * application wrote.
     *
     * @param string|null $configDir The application's configuration directory.
     *
     * @return array<string, mixed>
     *
     * @throws \RuntimeException on a loading error or invalid structure
     */
    public static function loadServerConfig(?string $configDir = null): array
    {
        $external = self::resolveExternalPath($configDir, self::SECURITY_FILE);

        if ($external !== null) {
            return self::readServerConfig($external);
        }

        return self::readServerConfig(
            __DIR__ . '/../config/' . self::SECURITY_FILE,
        );
    }

    /**
     * Loads the emoticon map shared by the endpoint and the host application.
     *
     * The search order is the same as for the server cap:
     *  1. `$configDir/texyla-emoticons.json`,
     *  2. `TEXYLA_CONFIG_DIR/texyla-emoticons.json`, if the constant is defined,
     *  3. `Texyla/config/texyla-emoticons.json` (Texy's native map).
     *
     * The file is a bare shortcut → replacement map. If it does not exist
     * in the application directory, the shipped one is used. If it exists
     * but is invalid (bad JSON, a list instead of an object, a non-string
     * value, or a canonical numeric key that PHP would turn into an int
     * and Texy would crash on when rendering), an exception is thrown: the
     * map must never silently change into something other than what the
     * application wrote. An empty map `{}` is legitimate and means no
     * emoticons.
     *
     * @param string|null $configDir The application's configuration directory.
     *
     * @return array<string, string>
     *
     * @throws \RuntimeException on a loading error or invalid structure
     */
    public static function loadEmoticons(?string $configDir = null): array
    {
        $external = self::resolveExternalPath($configDir, self::EMOTICONS_FILE);

        if ($external !== null) {
            return self::readEmoticons($external);
        }

        return self::readEmoticons(
            __DIR__ . '/../config/' . self::EMOTICONS_FILE,
        );
    }

    /**
     * Loads the Content-Type headers for the endpoint.
     *
     * @return array{request: string, response: string}
     *
     * @throws \RuntimeException on a loading error or invalid structure
     */
    public static function loadEndpointContentType(): array
    {
        if (self::$endpointContentTypeCache !== null) {
            return self::$endpointContentTypeCache;
        }

        $path = __DIR__ . '/../config/endpoint-content-type.json';
        $raw = @file_get_contents($path);

        if ($raw === false) {
            throw new \RuntimeException(
                sprintf('Nelze načíst content-type: %s', $path),
            );
        }

        try {
            $decoded = json_decode($raw, false, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException(
                sprintf('Neplatný JSON v content-type: %s', $e->getMessage()),
                0,
                $e,
            );
        }

        if (!$decoded instanceof \stdClass) {
            throw new \RuntimeException(
                'content-type.json musí být objekt.',
            );
        }

        $data = get_object_vars($decoded);

        if (!isset($data['request'], $data['response'])) {
            throw new \RuntimeException(
                'content-type.json musí obsahovat "request" a "response".',
            );
        }

        $request = $data['request'];
        $response = $data['response'];

        if (!is_string($request)) {
            throw new \RuntimeException(
                'content-type.json: "request" musí být řetězec.',
            );
        }

        if (!is_string($response)) {
            throw new \RuntimeException(
                'content-type.json: "response" musí být řetězec.',
            );
        }

        self::$endpointContentTypeCache = [
            'request' => $request,
            'response' => $response,
        ];
        return self::$endpointContentTypeCache;
    }

    /**
     * Determines whether a configuration exists in the application directory.
     *
     * @throws \RuntimeException on an invalid TEXYLA_CONFIG_DIR value
     */
    private static function resolveExternalPath(
        ?string $configDir,
        string $fileName,
    ): ?string {
        $directory = $configDir;

        if ($directory === null && defined('TEXYLA_CONFIG_DIR')) {
            $constant = constant('TEXYLA_CONFIG_DIR');

            if (!is_string($constant) || $constant === '') {
                throw new \RuntimeException(
                    'TEXYLA_CONFIG_DIR musí být neprázdný řetězec.',
                );
            }

            $directory = $constant;
        }

        if ($directory === null || $directory === '') {
            return null;
        }

        $path = rtrim($directory, '/\\')
            . DIRECTORY_SEPARATOR
            . $fileName;

        return is_file($path) ? $path : null;
    }

    /**
     * Loads and validates a single configuration file.
     *
     * @return array<string, mixed>
     *
     * @throws \RuntimeException on a loading error or invalid structure
     */
    private static function readServerConfig(string $path): array
    {
        if (array_key_exists($path, self::$serverConfigCache)) {
            return self::$serverConfigCache[$path];
        }

        $raw = @file_get_contents($path);

        if ($raw === false) {
            throw new \RuntimeException(
                sprintf('Nelze načíst konfiguraci zabezpečení: %s', $path),
            );
        }

        try {
            // Without associative decoding: "[]" must not merge with "{}".
            // An empty array would otherwise silently mean "no cap".
            $decoded = json_decode($raw, false, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException(
                sprintf(
                    'Neplatný JSON v konfiguraci zabezpečení (%s): %s',
                    $path,
                    $e->getMessage(),
                ),
                0,
                $e,
            );
        }

        if (!$decoded instanceof \stdClass) {
            throw new \RuntimeException(
                sprintf('Konfigurace zabezpečení musí být objekt: %s', $path),
            );
        }

        $data = get_object_vars($decoded);

        // An empty object means "no cap".
        if ($data === []) {
            self::$serverConfigCache[$path] = [];

            return [];
        }

        foreach ($data as $key => $_value) {
            if ($key !== 'serverConfig') {
                throw new \RuntimeException(
                    sprintf(
                        'Neznámý klíč v konfiguraci zabezpečení (%s): "%s".',
                        $path,
                        (string) $key,
                    ),
                );
            }
        }

        $serverConfig = $data['serverConfig'] ?? null;

        if ($serverConfig === null) {
            self::$serverConfigCache[$path] = [];

            return [];
        }

        if (!$serverConfig instanceof \stdClass) {
            throw new \RuntimeException(
                sprintf(
                    '"serverConfig" v konfiguraci zabezpečení musí být objekt nebo null: %s',
                    $path,
                ),
            );
        }

        // The root is an object by definition; nested values keep their
        // object/list identity for structural validation.
        // "serverConfig": {} means no cap.
        /** @var array<string, mixed> $converted */
        $converted = self::objectToArray(get_object_vars($serverConfig));
        self::$serverConfigCache[$path] = $converted;

        return $converted;
    }

    /**
     * Loads and validates a single emoticon map file.
     *
     * @return array<string, string>
     *
     * @throws \RuntimeException on a loading error or invalid structure
     */
    private static function readEmoticons(string $path): array
    {
        if (array_key_exists($path, self::$emoticonsCache)) {
            return self::$emoticonsCache[$path];
        }

        $raw = @file_get_contents($path);

        if ($raw === false) {
            throw new \RuntimeException(
                sprintf('Nelze načíst mapu emotikonů: %s', $path),
            );
        }

        try {
            // Without associative decoding: "[]" must not merge with "{}".
            // An empty array is not a map; an empty object means no
            // emoticons.
            $decoded = json_decode($raw, false, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \RuntimeException(
                sprintf(
                    'Neplatný JSON v mapě emotikonů (%s): %s',
                    $path,
                    $e->getMessage(),
                ),
                0,
                $e,
            );
        }

        if (!$decoded instanceof \stdClass) {
            throw new \RuntimeException(
                sprintf('Mapa emotikonů musí být objekt: %s', $path),
            );
        }

        $result = [];

        foreach (get_object_vars($decoded) as $key => $value) {
            // get_object_vars() converts a canonical numeric key ("0",
            // "123", "-123") to int, just like a PHP array; Texy would
            // crash when rendering with an int key, so it is invalid.
            // Keys like "08", "-0" or "+1" remain strings.
            if (is_int($key) || $key === '') {
                throw new \RuntimeException(
                    sprintf(
                        'Neplatný klíč v mapě emotikonů (%s): "%s".',
                        $path,
                        (string) $key,
                    ),
                );
            }

            if (!is_string($value)) {
                throw new \RuntimeException(
                    sprintf(
                        'Hodnota "%s" v mapě emotikonů musí být řetězec: %s',
                        $key,
                        $path,
                    ),
                );
            }

            $result[$key] = $value;
        }

        self::$emoticonsCache[$path] = $result;

        return $result;
    }

    /**
     * Converts a decoded JSON object to an array (recursively).
     *
     * An object whose keys would form a list in a PHP array (an empty
     * object `{}` or numeric keys `"0"`, `"1"`, …) is deliberately not
     * converted and remains a stdClass: otherwise it would become a list
     * and structural validation would accept it where JavaScript rejects
     * an object (e.g. `allowedClasses: {"0": "notice"}`). Places expecting
     * a map convert the stdClass themselves; places expecting a list
     * reject it, just like JavaScript.
     */
    public static function objectToArray(mixed $value): mixed
    {
        if ($value instanceof \stdClass) {
            $vars = get_object_vars($value);

            if (array_is_list($vars)) {
                return $value;
            }

            $result = [];

            foreach ($vars as $key => $item) {
                $result[$key] = self::objectToArray($item);
            }

            return $result;
        }

        if (is_array($value)) {
            return array_map(self::objectToArray(...), $value);
        }

        return $value;
    }
}
