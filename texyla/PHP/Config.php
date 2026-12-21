<?php

declare(strict_types=1);

namespace Texyla;

use Texy\Texy;

/**
 * Veřejná fasáda konfigurace Texyly.
 *
 * Implementace je rozdělená do interních tříd: {@see ConfigLoader} (načítání
 * souborů), {@see ConfigExtractor} (extrakce z Texy), {@see ConfigApplier}
 * (aplikace konfigurace od klienta) a {@see ServerCap} (serverový strop).
 */
final class Config
{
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
        return ConfigLoader::loadValidSyntaxKeys();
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
        return ConfigLoader::loadServerConfig($configDir);
    }

    /**
     * Načte mapu emotikonů sdílenou endpointem a hostitelskou aplikací.
     *
     * Pořadí hledání:
     *  1. `$configDir/texyla-emoticons.json` (adresář mimo balíček),
     *  2. `TEXYLA_CONFIG_DIR/texyla-emoticons.json`, je-li konstanta definovaná,
     *  3. `Texyla/config/texyla-emoticons.json` (nativní mapa Texy).
     *
     * Soubor je holá mapa zkratka → náhrada a je jediným místem, kde se
     * mapa nastavuje: endpoint ji použije pro náhled a hostitelská
     * aplikace tutéž mapu pro vlastní renderování, takže se náhled
     * nemůže rozejít s výsledkem. Přes textareu se mapa nepřenáší.
     *
     * Když soubor v adresáři aplikace neexistuje, použije se dodávaný.
     * Když existuje, ale je neplatný, vyhodí se výjimka. Prázdná mapa
     * `{}` znamená žádné emotikony.
     *
     * @param string|null $configDir Adresář s konfigurací aplikace.
     *
     * @return array<string, string>
     *
     * @throws \RuntimeException při chybě načtení nebo neplatné struktuře
     */
    public static function loadEmoticons(?string $configDir = null): array
    {
        return ConfigLoader::loadEmoticons($configDir);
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
        return ConfigLoader::loadEndpointContentType();
    }

    /**
     * Extrahuje serializovatelnou konfiguraci z Texy instance.
     *
     * @return array{
     *     allowedSyntax: list<string>,
     *     warnings: list<array{code: string, message: string, syntax: string}>,
     *     config: array<string, mixed>,
     *     htmlPolicy: array<string, mixed>,
     *     urlPolicy: array{linkPattern: ?string, imagePattern: ?string},
     *     htmlOutput: array<string, mixed>,
     * }
     */
    public static function extract(Texy $texy): array
    {
        return ConfigExtractor::extract($texy);
    }

    /**
     * Aplikuje konfiguraci na Texy instanci.
     *
     * Neplatné položky se ignorují, ostatní platné položky se aplikují.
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
     * Protne klientskou konfiguraci se serverovým stropem.
     *
     * Serverový strop má stejný tvar jako konfigurace instance. Texyla ho
     * nikdy nepoužije k rozšíření toho, co poslal klient – jen k zúžení.
     * Co server nezmíní, zůstává na klientovi. Klíč allowedSyntax nebo
     * htmlPolicy, který klient vůbec neposlal, se stropem nedoplňuje
     * (platí bezpečný výchozí stav z apply()). Výjimkou je config:
     * serverové hodnoty se vynucují vždy, i když klient blok config
     * vynechal nebo poslal neplatně.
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
     * @throws \InvalidArgumentException při neplatném serverovém stropu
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
