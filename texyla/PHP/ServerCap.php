<?php

declare(strict_types=1);

namespace Texyla;

use Texy\Texy;

/**
 * Serverový strop: omezení konfigurace od klienta (průnik klient × server).
 *
 * Interní třída. Veřejné rozhraní je fasáda {@see Config}.
 *
 * @internal
 */
final class ServerCap
{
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
        $messages = [
            'error' => [],
            'warning' => [],
        ];

        $knownOptions = ['allowedSyntax', 'config', 'htmlPolicy'];

        foreach ($server as $key => $_value) {
            if (!in_array($key, $knownOptions, true)) {
                throw new \InvalidArgumentException(
                    sprintf('Unknown server config option "%s".', $key),
                );
            }
        }

        $result = $requested;

        if (array_key_exists('allowedSyntax', $server)) {
            $result = self::constrainAllowedSyntax(
                $result,
                $server['allowedSyntax'],
                $messages,
            );
        }

        if (array_key_exists('config', $server)) {
            $result = self::constrainTexyConfig(
                $result,
                $server['config'],
                $messages,
            );
        }

        if (array_key_exists('htmlPolicy', $server)) {
            $result = self::constrainHtmlPolicy(
                $result,
                $server['htmlPolicy'],
                $messages,
            );
        }

        return [
            'config' => $result,
            'messages' => $messages,
        ];
    }

    /**
     * @param array<string, mixed> $requested
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     *
     * @return array<string, mixed>
     */
    private static function constrainAllowedSyntax(
        array $requested,
        mixed $server,
        array &$messages,
    ): array {
        if (!is_array($server) || !array_is_list($server)) {
            throw new \InvalidArgumentException(
                'Server config "allowedSyntax" must be a list of strings.',
            );
        }

        $validKeys = ConfigLoader::loadValidSyntaxKeys();
        $allowed = [];

        foreach ($server as $name) {
            if (!is_string($name) || !in_array($name, $validKeys, true)) {
                throw new \InvalidArgumentException(
                    'Server config "allowedSyntax" contains an unknown syntax.',
                );
            }

            $allowed[] = $name;
        }

        if (!array_key_exists('allowedSyntax', $requested)) {
            return $requested;
        }

        $client = $requested['allowedSyntax'];

        if (!is_array($client) || !array_is_list($client)) {
            // Neplatný tvar ohlásí až apply() – tady ho neměníme.
            return $requested;
        }

        $kept = [];
        $removed = [];

        foreach ($client as $name) {
            if (is_string($name) && !in_array($name, $allowed, true)) {
                $removed[] = $name;

                continue;
            }

            $kept[] = $name;
        }

        foreach ($removed as $name) {
            ConfigMessages::addWarning(
                $messages,
                'SERVER_RESTRICTED_SYNTAX',
                sprintf(
                    'Syntax "%s" is not allowed by the server configuration.',
                    $name,
                ),
                ['syntax' => $name],
            );
        }

        $requested['allowedSyntax'] = $kept;

        return $requested;
    }

    /**
     * @param array<string, mixed> $requested
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     *
     * @return array<string, mixed>
     */
    private static function constrainTexyConfig(
        array $requested,
        mixed $server,
        array &$messages,
    ): array {
        $server = self::mapToArray($server);

        if ($server === null) {
            throw new \InvalidArgumentException(
                'Server config "config" must be an object.',
            );
        }

        foreach ($server as $key => $value) {
            if (!in_array($key, TexyConfigRules::SERVER_CONFIG_KEYS, true)) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'Unknown server config option "config.%s".',
                        $key,
                    ),
                );
            }

            self::assertServerConfigValue($key, $value);
        }

        if ($server === []) {
            return $requested;
        }

        // Serverové hodnoty config se vynucují vždy, i když klient blok
        // config vůbec neposlal nebo ho poslal neplatně. Jinak by vynechání
        // bloku obešlo vynucení, které při "config": {} platí. Neplatný
        // tvar se ohlásí stejnou chybou, jakou by dal apply().
        $current = self::mapToArray($requested['config'] ?? null);

        if (!array_key_exists('config', $requested)) {
            $current = [];
        } elseif ($current === null) {
            ConfigMessages::addError(
                $messages,
                'INVALID_TEXY_CONFIG',
                'config must be an object.',
            );
            $current = [];
        }

        foreach ($server as $key => $value) {
            $hadValue = array_key_exists($key, $current);
            $previous = $current[$key] ?? null;

            $current[$key] = $value;

            if ($hadValue && $previous !== $value) {
                ConfigMessages::addWarning(
                    $messages,
                    'SERVER_FORCED_CONFIG',
                    sprintf(
                        'config.%s was overridden by the server configuration.',
                        $key,
                    ),
                    ['option' => $key],
                );
            }
        }

        $requested['config'] = $current;

        return $requested;
    }

    /**
     * @param array<string, mixed> $requested
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     *
     * @return array<string, mixed>
     */
    private static function constrainHtmlPolicy(
        array $requested,
        mixed $server,
        array &$messages,
    ): array {
        $server = self::mapToArray($server);

        if ($server === null) {
            throw new \InvalidArgumentException(
                'Server config "htmlPolicy" must be an object.',
            );
        }

        $knownOptions = ['allowedTags', 'allowedClasses', 'allowedStyles'];

        // Serverové hodnoty se validují vždy, i když klient htmlPolicy
        // neposlal nebo poslal neplatně. Neplatný strop je chyba nasazení
        // a nesmí tiše projít jen proto, že se zrovna neuplatnil.
        $validated = [];

        foreach ($server as $key => $value) {
            if (!in_array($key, $knownOptions, true)) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'Unknown server config option "htmlPolicy.%s".',
                        $key,
                    ),
                );
            }

            $validated[$key] = $key === 'allowedTags'
                ? self::serverTags($value)
                : self::serverBooleanOrList($value, $key);
        }

        $current = self::mapToArray($requested['htmlPolicy'] ?? null);

        if ($current === null) {
            return $requested;
        }

        foreach ($validated as $key => $serverValue) {
            if (!array_key_exists($key, $current)) {
                continue;
            }

            $clientValue = $current[$key];

            if (!is_array($clientValue) && !is_bool($clientValue)) {
                continue;
            }

            $effective = $key === 'allowedTags'
                ? self::constrainTags($clientValue, $serverValue)
                : self::constrainBooleanOrList($clientValue, $serverValue);

            if ($effective !== $clientValue) {
                ConfigMessages::addWarning(
                    $messages,
                    'SERVER_RESTRICTED_HTML_POLICY',
                    sprintf(
                        'htmlPolicy.%s was restricted by the server configuration.',
                        $key,
                    ),
                    ['option' => $key],
                );
            }

            $current[$key] = $effective;
        }

        $requested['htmlPolicy'] = $current;

        return $requested;
    }

    /** @return array<string, mixed>|bool */
    private static function serverTags(mixed $value): array|bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $value = self::mapToArray($value);

        if ($value === null) {
            throw new \InvalidArgumentException(
                'Server config "htmlPolicy.allowedTags" must be a boolean or object.',
            );
        }

        foreach ($value as $tag => $attributes) {
            if (
                !is_string($tag)
                || preg_match(TexyConfigRules::TAG_NAME_PATTERN, $tag) !== 1
            ) {
                throw new \InvalidArgumentException(
                    'Server config "htmlPolicy.allowedTags" keys must be HTML tag names.',
                );
            }

            if (is_bool($attributes) || is_string($attributes)) {
                continue;
            }

            if (!is_array($attributes) || !array_is_list($attributes)) {
                throw new \InvalidArgumentException(
                    'Server config "htmlPolicy.allowedTags" values must be boolean, string, or list of strings.',
                );
            }

            foreach ($attributes as $attribute) {
                if (!is_string($attribute)) {
                    throw new \InvalidArgumentException(
                        'Server config "htmlPolicy.allowedTags" attribute lists must contain strings only.',
                    );
                }
            }
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /** @return array<int, string>|bool */
    private static function serverBooleanOrList(
        mixed $value,
        string $key,
    ): array|bool {
        if (is_bool($value)) {
            return $value;
        }

        if (!is_array($value) || !array_is_list($value)) {
            throw new \InvalidArgumentException(
                sprintf(
                    'Server config "htmlPolicy.%s" must be a boolean or list of strings.',
                    $key,
                ),
            );
        }

        $result = [];

        foreach ($value as $item) {
            if (!is_string($item)) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'Server config "htmlPolicy.%s" must contain strings only.',
                        $key,
                    ),
                );
            }

            $result[] = $item;
        }

        return $result;
    }

    /**
     * @param array<mixed, mixed>|bool $requested
     * @param array<mixed, mixed>|bool $server
     *
     * @return array<mixed, mixed>|bool
     */
    private static function constrainTags(
        array|bool $requested,
        array|bool $server,
    ): array|bool {
        if ($server === false || $requested === false) {
            return false;
        }

        if ($server === true) {
            return $requested;
        }

        if ($requested === true) {
            return $server;
        }

        // Názvy tagů se porovnávají bez ohledu na velikost písmen (jako v Texy
        // i v HTML). Ve výsledku zůstává zápis, který poslal klient.
        $requestedTags = self::tagsByLowercaseName($requested);
        $result = [];

        foreach (self::tagsByLowercaseName($server) as $name => [, $serverAttributes]) {
            if (!isset($requestedTags[$name])) {
                continue;
            }

            [$requestedKey, $requestedAttributes] = $requestedTags[$name];

            $result[$requestedKey] = self::constrainAttributes(
                $requestedAttributes,
                $serverAttributes,
            );
        }

        return $result;
    }

    /**
     * Seskupí tagy podle názvu malými písmeny. Postupuje jako Texy:
     * klíč zapsaný přesně malými písmeny má přednost, jinak vyhrává první.
     * Neřetězcové klíče se přeskočí (později je odmítne `ConfigApplier`).
     *
     * @param array<mixed, mixed> $tags
     *
     * @return array<string, array{string, mixed}> název malými písmeny => [původní klíč, hodnota]
     */
    private static function tagsByLowercaseName(array $tags): array
    {
        $result = [];

        foreach ($tags as $key => $value) {
            if (!is_string($key)) {
                continue;
            }

            $name = strtolower($key);

            if (!isset($result[$name]) || $key === $name) {
                $result[$name] = [$key, $value];
            }
        }

        return $result;
    }

    /**
     * @param array<mixed, mixed>|bool $requested
     * @param array<mixed, mixed>|bool $server
     *
     * @return array<mixed, mixed>|bool
     */
    private static function constrainBooleanOrList(
        array|bool $requested,
        array|bool $server,
    ): array|bool {
        if ($server === false || $requested === false) {
            return false;
        }

        if ($server === true) {
            return $requested;
        }

        if ($requested === true) {
            return $server;
        }

        return array_values(
            array_intersect(
                self::stringItems($requested),
                self::stringItems($server),
            ),
        );
    }

    /**
     * Průnik atributů jednoho tagu (klient × server).
     *
     * Hodnotu u tagu čte Texy 4 takto (`HtmlPolicy::getAllowedAttrs()`):
     *  - `true` = libovolné atributy,
     *  - seznam = jen vyjmenované atributy,
     *  - cokoli jiného (`false`, `''`, jiný řetězec) = tag je povolený,
     *    ale bez atributů.
     *
     * Výsledek nikdy nepovolí víc, než chtěl klient, ani víc, než dovolí
     * server.
     *
     * @param mixed $requested
     * @param mixed $server
     *
     * @return array<int, string>|bool|string
     */
    private static function constrainAttributes(
        mixed $requested,
        mixed $server,
    ): array|bool|string {
        if ($server === true) {
            return self::attributeValue($requested);
        }

        if ($requested === true) {
            return self::attributeValue($server);
        }

        if (!is_array($requested)) {
            // Klient sám nechce žádné atributy; nic se nerozšiřuje.
            return self::attributeValue($requested);
        }

        if (!is_array($server)) {
            // Server atributy nedovoluje.
            return self::attributeValue($server);
        }

        // Názvy atributů se porovnávají bez ohledu na velikost písmen (jako
        // v Texy); u zachovaných položek zůstává zápis od klienta.
        $serverNames = array_map('strtolower', self::stringItems($server));

        return array_values(
            array_filter(
                self::stringItems($requested),
                static fn (string $attribute): bool => in_array(
                    strtolower($attribute),
                    $serverNames,
                    true,
                ),
            ),
        );
    }

    /** @return array<int, string>|bool|string */
    private static function attributeValue(mixed $value): array|bool|string
    {
        if (is_bool($value) || is_string($value)) {
            return $value;
        }

        if (is_array($value)) {
            return self::stringItems($value);
        }

        throw new \InvalidArgumentException(
            'Server config "htmlPolicy.allowedTags" contains an invalid value.',
        );
    }

    /**
     * @param array<mixed, mixed> $values
     *
     * @return array<int, string>
     */
    private static function stringItems(array $values): array
    {
        $result = [];

        foreach ($values as $value) {
            if (is_string($value)) {
                $result[] = $value;
            }
        }

        return $result;
    }

    private static function assertServerConfigValue(
        string $key,
        mixed $value,
    ): void {
        if (in_array($key, ['locale', 'headingIdPrefix'], true)) {
            if (!is_string($value)) {
                throw new \InvalidArgumentException(
                    sprintf('Server config "config.%s" must be a string.', $key),
                );
            }

            if ($key === 'locale') {
                $locales = (new Texy())->config->locales;

                if (!array_key_exists($value, $locales)) {
                    throw new \InvalidArgumentException(
                        sprintf(
                            'Server config "config.locale" must be one of: %s.',
                            implode(
                                ', ',
                                array_map('strval', array_keys($locales)),
                            ),
                        ),
                    );
                }
            }


            return;
        }

        if ($key === 'hyphenationWordLimit') {
            if (
                !is_int($value)
                || $value < TexyConfigRules::MIN_HYPHENATION_WORD_LIMIT
                || $value > TexyConfigRules::MAX_HYPHENATION_WORD_LIMIT
            ) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'Server config "config.hyphenationWordLimit" must be an integer between %d and %d.',
                        TexyConfigRules::MIN_HYPHENATION_WORD_LIMIT,
                        TexyConfigRules::MAX_HYPHENATION_WORD_LIMIT,
                    ),
                );
            }

            return;
        }

        if ($key === 'headingTop') {
            if (!is_int($value) || $value < 1 || $value > 6) {
                throw new \InvalidArgumentException(
                    'Server config "config.headingTop" must be an integer between 1 and 6.',
                );
            }

            return;
        }

        // Zbývající klíče (typography, hyphenation, headingIds, mergeLines)
        // jsou booleovské – stejně striktně jako u klienta v apply().
        // Číslo 0/1 by jinak tiše prošlo a apply() by vynucenou hodnotu
        // odmítl jako chybu klienta.
        if (!is_bool($value)) {
            throw new \InvalidArgumentException(
                sprintf(
                    'Server config "config.%s" must be a boolean.',
                    $key,
                ),
            );
        }
    }

    /**
     * Hodnota na místě, kde se čeká objekt/mapa. JSON objekt si
     * z dekódování zachovává identitu (stdClass), aby se nezaměnil
     * se seznamem ani při číselných klíčích; tady se převede na pole.
     * Prázdné pole `[]` je prázdná mapa, neprázdný seznam ani jiný
     * typ mapou není (null).
     *
     * @return array<mixed, mixed>|null
     */
    private static function mapToArray(mixed $value): ?array
    {
        if ($value instanceof \stdClass) {
            return get_object_vars($value);
        }

        if (is_array($value) && ($value === [] || !array_is_list($value))) {
            return $value;
        }

        return null;
    }
}
