<?php

declare(strict_types=1);

namespace Texyla;

use Texy\Texy;

/**
 * Public facade for Texyla configuration.
 *
 * The implementation is split into internal classes: {@see ConfigLoader}
 * (loading files), {@see ConfigExtractor} (extraction from Texy),
 * {@see ConfigApplier} (applying client configuration) and
 * {@see ServerCap} (the server cap).
 */
final class Config
{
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
        return ConfigLoader::loadValidSyntaxKeys();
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
        return ConfigLoader::loadServerConfig($configDir);
    }

    /**
     * Loads the emoticon map shared by the endpoint and the host application.
     *
     * Search order:
     *  1. `$configDir/texyla-emoticons.json` (a directory outside the package),
     *  2. `TEXYLA_CONFIG_DIR/texyla-emoticons.json`, if the constant is defined,
     *  3. `Texyla/config/texyla-emoticons.json` (Texy's native map).
     *
     * The file is a bare shortcut → replacement map and the only place where
     * the map is configured: the endpoint uses it for the preview and the
     * host application uses the same map for its own rendering, so the
     * preview cannot diverge from the result. The map is not transferred
     * through the textarea.
     *
     * If the file does not exist in the application directory, the shipped
     * one is used. If it exists but is invalid, an exception is thrown. An
     * empty map `{}` means no emoticons.
     *
     * @param string|null $configDir The application's configuration directory.
     *
     * @return array<string, string>
     *
     * @throws \RuntimeException on a loading error or invalid structure
     */
    public static function loadEmoticons(?string $configDir = null): array
    {
        return ConfigLoader::loadEmoticons($configDir);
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
        return ConfigLoader::loadEndpointContentType();
    }

    /**
     * Extracts the serializable configuration from a Texy instance.
     *
     * @return array{
     *     allowedSyntax: list<string>,
     *     warnings: list<array{code: string, message: string, syntax?: string, option?: string, params?: array<string, string>}>,
     *     config: array<string, mixed>,
     *     htmlPolicy: array<string, mixed>,
     *     urlPolicy: array{linkSchemes: list<string>, imageSchemes: list<string>},
     *     htmlOutput: array<string, mixed>,
     * }
     */
    public static function extract(Texy $texy): array
    {
        return ConfigExtractor::extract($texy);
    }

    /**
     * Applies configuration to a Texy instance.
     *
     * Invalid items are ignored; the remaining valid items are applied.
     *
     * @param array<string, mixed> $config
     *
     * @return array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * }
     */
    public static function apply(Texy $texy, array $config): array
    {
        return ConfigApplier::apply($texy, $config);
    }

    /**
     * Intersects the client configuration with the server cap.
     *
     * The server cap has the same shape as the instance configuration.
     * Texyla never uses it to broaden what the client sent — only to narrow
     * it. Whatever the server does not mention is left to the client. An
     * allowedSyntax or htmlPolicy key that the client did not send at all
     * is not filled in from the cap (the safe default state from apply()
     * applies). The exception is config: server values are always enforced,
     * even if the client omitted the config block or sent it invalid.
     * urlPolicy is intersected with the server's scheme lists, or with
     * the shipped default schemes when the cap has no urlPolicy section.
     *
     * @param array<string, mixed> $requested
     * @param array<string, mixed> $server
     *
     * @return array{
     *     config: array<string, mixed>,
     *     messages: array{
     *         error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *         warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     *     }
     * }
     *
     * @throws \InvalidArgumentException on an invalid server cap
     */
    public static function constrain(array $requested, array $server): array
    {
        return ServerCap::constrain($requested, $server);
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function toJson(array $config): string
    {
        return ConfigExtractor::toJson($config);
    }
}
