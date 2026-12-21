<?php

declare(strict_types=1);

namespace Texyla;

use Texy\Texy;

/**
 * Načítání konfiguračních souborů: registr platných syntaxí, serverový strop, mapa emotikonů a Content-Type endpointu.
 *
 * Interní třída. Veřejné rozhraní je fasáda {@see Config}.
 *
 * @internal
 */
final class ConfigLoader
{
    /**
     * Cache pro loadValidSyntaxKeys().
     *
     * @var list<string>|null
     */
    private static ?array $validSyntaxKeysCache = null;

    /**
     * Cache načtených konfigurací zabezpečení podle cesty.
     *
     * @var array<string, array<string, mixed>>
     */
    private static array $serverConfigCache = [];

    /**
     * Název konfiguračního souboru, který se hledá v adresáři aplikace.
     */
    private const SECURITY_FILE = 'texyla-security.json';

    /**
     * Cache načtených map emotikonů podle cesty.
     *
     * @var array<string, array<string, string>>
     */
    private static array $emoticonsCache = [];

    private const EMOTICONS_FILE = 'texyla-emoticons.json';

    /**
     * Cache pro loadEndpointContentType().
     *
     * @var array{request: string, response: string}|null
     */
    private static ?array $endpointContentTypeCache = null;

    /**
     * Načte registr platných syntaxí Texy 4.
     *
     * Zdroj: Texyla/config/valid-syntax-keys.json — jediný zdroj pravdy
     * pro PHP i JS/TS. Obsahuje všechny nativní syntaxe Texy 4.
     *
     * @return list<string>
     *
     * @throws \RuntimeException při chybě načtení nebo neplatné struktuře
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
            // Bez asociativního dekódování: "{}" a "[]" se nesmí slít.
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
     * Načte serverový strop.
     *
     * Pořadí hledání:
     *  1. `$configDir/texyla-security.json` (adresář mimo balíček),
     *  2. `TEXYLA_CONFIG_DIR/texyla-security.json`, je-li konstanta definovaná,
     *  3. `Texyla/config/texyla-security.json` (soubor dodávaný s knihovnou).
     *
     * Když soubor v adresáři aplikace neexistuje, použije se dodávaný.
     * Když existuje, ale je neplatný, vyhodí se výjimka: politika se
     * nikdy nesmí tiše změnit na jinou, než jakou aplikace napsala.
     *
     * @param string|null $configDir Adresář s konfigurací aplikace.
     *
     * @return array<string, mixed>
     *
     * @throws \RuntimeException při chybě načtení nebo neplatné struktuře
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
     * Načte mapu emotikonů sdílenou endpointem a hostitelskou aplikací.
     *
     * Pořadí hledání je stejné jako u serverového stropu:
     *  1. `$configDir/texyla-emoticons.json`,
     *  2. `TEXYLA_CONFIG_DIR/texyla-emoticons.json`, je-li konstanta definovaná,
     *  3. `Texyla/config/texyla-emoticons.json` (nativní mapa Texy).
     *
     * Soubor je holá mapa zkratka → náhrada. Když v adresáři aplikace
     * neexistuje, použije se dodávaný. Když existuje, ale je neplatný
     * (špatný JSON, seznam místo objektu, neřetězcová hodnota nebo
     * kanonický číselný klíč, který by PHP změnilo na int a Texy by
     * při renderu spadla), vyhodí se výjimka: mapa se nikdy nesmí tiše
     * změnit na jinou, než jakou aplikace napsala. Prázdná mapa `{}`
     * je legitimní a znamená žádné emotikony.
     *
     * @param string|null $configDir Adresář s konfigurací aplikace.
     *
     * @return array<string, string>
     *
     * @throws \RuntimeException při chybě načtení nebo neplatné struktuře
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
     * Načte Content-Type hlavičky pro endpoint.
     *
     * @return array{request: string, response: string}
     *
     * @throws \RuntimeException při chybě načtení nebo neplatné struktuře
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
     * Zjistí, zda existuje konfigurace v adresáři aplikace.
     *
     * @throws \RuntimeException při neplatné hodnotě TEXYLA_CONFIG_DIR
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
     * Načte a zvaliduje jeden konfigurační soubor.
     *
     * @return array<string, mixed>
     *
     * @throws \RuntimeException při chybě načtení nebo neplatné struktuře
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
            // Bez asociativního dekódování: "[]" se nesmí slít s "{}".
            // Prázdné pole by jinak tiše znamenalo "žádný strop".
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

        // Prázdný objekt znamená "žádný strop".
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

        // Kořen je objekt z definice; vnořené hodnoty si identitu
        // objekt/seznam zachovávají pro strukturální validaci.
        // "serverConfig": {} znamená žádný strop.
        /** @var array<string, mixed> $converted */
        $converted = self::objectToArray(get_object_vars($serverConfig));
        self::$serverConfigCache[$path] = $converted;

        return $converted;
    }

    /**
     * Načte a zvaliduje jeden soubor s mapou emotikonů.
     *
     * @return array<string, string>
     *
     * @throws \RuntimeException při chybě načtení nebo neplatné struktuře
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
            // Bez asociativního dekódování: "[]" se nesmí slít s "{}".
            // Prázdné pole není mapa; prázdný objekt znamená žádné
            // emotikony.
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
            // get_object_vars() kanonický číselný klíč ("0", "123",
            // "-123") převede na int stejně jako PHP pole; Texy by
            // s int klíčem při renderu spadla, proto je neplatný.
            // Klíče jako "08", "-0" nebo "+1" zůstávají řetězce.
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
     * Převede dekódovaný JSON objekt na pole (rekurzivně).
     *
     * Objekt, jehož klíče by v PHP poli vytvořily seznam (prázdný
     * objekt `{}` nebo číselné klíče `"0"`, `"1"`, …), se záměrně
     * nepřevádí a zůstává stdClass: jinak by se z něj stal seznam
     * a strukturální validace by ho přijala tam, kde JavaScript
     * objekt odmítá (např. `allowedClasses: {"0": "notice"}`).
     * Místa čekající mapu si stdClass převedou sama, místa čekající
     * seznam ho odmítnou stejně jako JavaScript.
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
