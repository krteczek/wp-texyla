<?php

declare(strict_types=1);

namespace Texyla;

use Texy\Texy;

/**
 * Server cap: limiting the client configuration (client × server
 * intersection).
 *
 * Internal class. The public interface is the {@see Config} facade.
 *
 * @internal
 */
final class ServerCap
{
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
     * urlPolicy is intersected with the server's scheme lists; when the
     * cap has no urlPolicy section, the shipped default schemes apply
     * ({@see UrlPolicyRules::DEFAULT_LINK_SCHEMES}), so a public endpoint
     * is covered even without its own cap file section. The htmlOutput
     * block is not a cap section, but its security-relevant fields are
     * checked against the effective policies: a base URL must not carry
     * a scheme the effective urlPolicy forbids, a generated tag must be
     * on the structural allowlist for its field, and a generated class
     * must satisfy the cap's allowedClasses when the cap names it —
     * otherwise htmlOutput would bypass the policies.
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
        $messages = [
            'error' => [],
            'warning' => [],
        ];

        $knownOptions = ['allowedSyntax', 'config', 'htmlPolicy', 'urlPolicy'];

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

        $result = self::constrainUrlPolicy(
            $result,
            $server['urlPolicy'] ?? null,
            array_key_exists('urlPolicy', $server),
            $messages,
        );

        $result = self::constrainHtmlOutput($result, $server, $messages);

        return [
            'config' => $result,
            'messages' => $messages,
        ];
    }

    /**
     * Intersects the client's URL schemes with the server's scheme lists.
     *
     * The client may narrow freely and broaden only up to the server cap;
     * broadening past it requires editing texyla-security.json on the
     * server. A missing section (or a missing list within it) means the
     * shipped default schemes; an explicit null section is an invalid
     * cap, like a null in any other cap section. The registry is the
     * absolute ceiling: a server list naming a scheme outside it is an
     * invalid cap, a hard error like any other invalid cap value.
     *
     * @param array<string, mixed> $requested
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     *
     * @return array<string, mixed>
     */
    private static function constrainUrlPolicy(
        array $requested,
        mixed $server,
        bool $serverPresent,
        array &$messages,
    ): array {
        $defaults = [
            'linkSchemes' => UrlPolicyRules::DEFAULT_LINK_SCHEMES,
            'imageSchemes' => UrlPolicyRules::DEFAULT_IMAGE_SCHEMES,
        ];

        // Server values are always validated, even if the client did not
        // send urlPolicy: an invalid cap is a deployment error.
        $allowed = $defaults;

        if ($serverPresent) {
            $server = self::mapToArray($server);

            if ($server === null) {
                throw new \InvalidArgumentException(
                    'Server config "urlPolicy" must be an object.',
                );
            }

            foreach ($server as $key => $value) {
                if (!array_key_exists($key, $defaults)) {
                    throw new \InvalidArgumentException(
                        sprintf(
                            'Unknown server config option "urlPolicy.%s".',
                            $key,
                        ),
                    );
                }

                $kind = $key === 'linkSchemes' ? 'link' : 'image';
                $allowed[$key] = self::serverSchemes($value, $key, $kind);
            }
        }

        $current = self::mapToArray($requested['urlPolicy'] ?? null);

        if ($current === null) {
            // Absent or invalid shape: apply()'s safe default (no scheme)
            // or its error applies; nothing to intersect.
            return $requested;
        }

        $restricted = false;

        foreach (['linkSchemes', 'imageSchemes'] as $option) {
            if (!array_key_exists($option, $current)) {
                continue;
            }

            $kind = $option === 'linkSchemes' ? 'link' : 'image';
            $schemes = UrlPolicyRules::validateSchemeList(
                $current[$option],
                $kind,
            );

            if ($schemes === null) {
                // Not a list of registry schemes: apply() reports it and
                // keeps the safe default.
                continue;
            }

            $effective = array_values(
                array_intersect($schemes, $allowed[$option]),
            );

            if ($effective !== $schemes) {
                $restricted = true;

                ConfigMessages::addWarning(
                    $messages,
                    'SERVER_RESTRICTED_URL_POLICY',
                    sprintf(
                        'urlPolicy.%s was restricted by the server configuration.',
                        $option,
                    ),
                    ['option' => $option],
                );
            }

            $current[$option] = $effective;
        }

        // Written back only on an actual restriction, like htmlPolicy:
        // an untouched client block keeps its exact shape.
        if ($restricted) {
            $requested['urlPolicy'] = $current;
        }

        return $requested;
    }

    /**
     * @param 'link'|'image' $kind
     *
     * @return list<string>
     */
    private static function serverSchemes(
        mixed $value,
        string $key,
        string $kind,
    ): array {
        if (!is_array($value) || !array_is_list($value)) {
            throw new \InvalidArgumentException(
                sprintf(
                    'Server config "urlPolicy.%s" must be a list of strings.',
                    $key,
                ),
            );
        }

        $registry = ConfigLoader::loadUrlSchemes()[$kind];
        $result = [];

        foreach ($value as $scheme) {
            if (!is_string($scheme) || !in_array($scheme, $registry, true)) {
                throw new \InvalidArgumentException(
                    sprintf(
                        'Server config "urlPolicy.%s" contains a scheme outside the url-schemes registry.',
                        $key,
                    ),
                );
            }

            $result[] = $scheme;
        }

        return $result;
    }

    /** Texy's default phrase tags, restored for a restricted phrase. */
    private const DEFAULT_PHRASE_TAGS = [
        'strong' => 'strong',
        'emphasis' => 'em',
        'strong-emphasis' => 'strong',
        'inserted' => 'ins',
        'deleted' => 'del',
        'superscript' => 'sup',
        'subscript' => 'sub',
        'span' => 'span',
        'abbreviation' => 'abbr',
        'quote' => 'q',
        'code' => 'code',
    ];

    /**
     * Checks the security-relevant htmlOutput fields against the
     * effective htmlPolicy and urlPolicy (after the cap intersection).
     * Texy prepends linkBaseUrl/imageBaseUrl to a URL it has already
     * checked, emits phraseTags/figureTag/imageParagraphTag without
     * consulting allowedTags, and emits generated classes without
     * consulting allowedClasses, so without this step a forged client
     * configuration could turn a relative link into a javascript: one,
     * a strong phrase into a script element, or dress the preview in
     * the site's own CSS classes. A restricted value is
     * replaced by the Texy default (no base URL, the default tag) and
     * reported like any other cap restriction.
     *
     * @param array<string, mixed> $requested
     * @param array<string, mixed> $server
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     *
     * @return array<string, mixed>
     */
    private static function constrainHtmlOutput(
        array $requested,
        array $server,
        array &$messages,
    ): array {
        $htmlOutput = self::mapToArray($requested['htmlOutput'] ?? null, allowEmptyList: false);

        if ($htmlOutput === null) {
            // Absent or invalid shape: apply() reports it, nothing to check.
            return $requested;
        }

        $restricted = false;

        foreach (['linkBaseUrl' => 'linkSchemes', 'imageBaseUrl' => 'imageSchemes'] as $key => $option) {
            $base = $htmlOutput[$key] ?? null;

            if (!is_string($base) || $base === '') {
                continue;
            }

            if (!self::baseUrlAllowed($base, self::effectiveSchemes($requested, $option))) {
                $htmlOutput[$key] = null;
                $restricted = true;
                self::htmlOutputRestricted($messages, $key);
            }
        }

        foreach ([
            'figureTag' => ['figure', TexyConfigRules::FIGURE_TAGS],
            'imageParagraphTag' => ['div', TexyConfigRules::IMAGE_PARAGRAPH_TAGS],
        ] as $key => [$default, $allowlist]) {
            $tag = $htmlOutput[$key] ?? null;

            if (is_string($tag) && !in_array(strtolower($tag), $allowlist, true)) {
                $htmlOutput[$key] = $default;
                $restricted = true;
                self::htmlOutputRestricted($messages, $key);
            }
        }

        $allowedClasses = self::capAllowedClasses($server);

        if ($allowedClasses !== null) {
            foreach (['emoticonClass', 'figureClass'] as $key) {
                $class = $htmlOutput[$key] ?? null;

                if (is_string($class) && $class !== '' && !self::generatedClassAllowed($class, $allowedClasses)) {
                    $htmlOutput[$key] = null;
                    $restricted = true;
                    self::htmlOutputRestricted($messages, $key);
                }
            }

            foreach ([
                'textAlignClasses',
                'verticalAlignClasses',
                'floatClasses',
                'horizontalRuleClasses',
            ] as $key) {
                $map = self::mapToArray($htmlOutput[$key] ?? null);

                if ($map === null) {
                    continue;
                }

                $mapRestricted = false;

                foreach ($map as $name => $class) {
                    if (is_string($class) && $class !== '' && !self::generatedClassAllowed($class, $allowedClasses)) {
                        $map[$name] = null;
                        $mapRestricted = true;
                        self::htmlOutputRestricted($messages, $key . '.' . $name);
                    }
                }

                if ($mapRestricted) {
                    $htmlOutput[$key] = $map;
                    $restricted = true;
                }
            }
        }

        $phraseTags = self::mapToArray($htmlOutput['phraseTags'] ?? null);

        if ($phraseTags !== null) {
            foreach ($phraseTags as $phrase => $tag) {
                if (!is_string($tag) || in_array(strtolower($tag), TexyConfigRules::PHRASE_TAGS, true)) {
                    continue;
                }

                $phraseTags[$phrase] = self::DEFAULT_PHRASE_TAGS[$phrase] ?? 'span';
                $restricted = true;
                self::htmlOutputRestricted($messages, 'phraseTags.' . $phrase);
            }

            if ($restricted) {
                $htmlOutput['phraseTags'] = $phraseTags;
            }
        }

        // Written back only on an actual restriction, like htmlPolicy.
        if ($restricted) {
            $requested['htmlOutput'] = $htmlOutput;
        }

        return $requested;
    }

    /**
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     */
    private static function htmlOutputRestricted(array &$messages, string $option): void
    {
        ConfigMessages::addWarning(
            $messages,
            'SERVER_RESTRICTED_HTML_OUTPUT',
            sprintf(
                'htmlOutput.%s was restricted by the server configuration.',
                $option,
            ),
            ['option' => $option],
        );
    }

    /**
     * The scheme list apply() will end up with: the client's list after
     * the cap intersection, or no scheme when the block or the list is
     * absent or invalid (apply()'s safe default).
     *
     * @param array<string, mixed> $requested
     *
     * @return list<string>
     */
    private static function effectiveSchemes(array $requested, string $option): array
    {
        $urlPolicy = self::mapToArray($requested['urlPolicy'] ?? null, allowEmptyList: false);

        if ($urlPolicy === null || !array_key_exists($option, $urlPolicy)) {
            return [];
        }

        $kind = $option === 'linkSchemes' ? 'link' : 'image';

        return UrlPolicyRules::validateSchemeList($urlPolicy[$option], $kind) ?? [];
    }

    /**
     * The cap's allowedClasses, or null when the cap does not name it
     * (then generated classes are unrestricted, the usual cap
     * semantics). The cap governs, not the client: a forged client
     * configuration claiming allowedClasses true must not smuggle
     * generated classes past a cap that forbids them. The value was
     * already validated by constrainHtmlPolicy() when present.
     *
     * @param array<string, mixed> $server
     *
     * @return array<int, string>|bool|null
     */
    private static function capAllowedClasses(array $server): array|bool|null
    {
        $htmlPolicy = self::mapToArray($server['htmlPolicy'] ?? null);

        if ($htmlPolicy === null || !array_key_exists('allowedClasses', $htmlPolicy)) {
            return null;
        }

        $allowedClasses = $htmlPolicy['allowedClasses'];

        if (is_bool($allowedClasses)) {
            return $allowedClasses;
        }

        if (!is_array($allowedClasses)) {
            return null;
        }

        return self::stringItems($allowedClasses);
    }

    /** @param array<int, string>|bool $allowedClasses */
    private static function generatedClassAllowed(string $class, array|bool $allowedClasses): bool
    {
        if ($allowedClasses === true) {
            return true;
        }

        if (!is_array($allowedClasses)) {
            return false;
        }

        $names = preg_split('/\s+/', trim($class));

        foreach ($names === false ? [] : $names as $name) {
            if ($name !== '' && !in_array($name, $allowedClasses, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * A base URL is allowed when it is relative (Texy prepends it to a
     * checked relative URL) or carries a scheme from the effective
     * list; an absolute base must name its scheme, so a
     * protocol-relative base is refused. Whitespace, control
     * characters and backslashes are
     * refused outright: browsers strip or reinterpret them, so
     * "java\tscript:" or "\\host" must not slip past the scheme check.
     *
     * @param list<string> $schemes
     */
    private static function baseUrlAllowed(string $base, array $schemes): bool
    {
        if (preg_match('/[\x00-\x20\x7F\\\\]/', $base) === 1) {
            return false;
        }

        if (str_starts_with($base, '//')) {
            return false;
        }

        if (preg_match('/^([a-zA-Z][a-zA-Z0-9+.-]*):/', $base, $matches) === 1) {
            return in_array(strtolower($matches[1]), $schemes, true);
        }

        return true;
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
            // apply() reports the invalid shape — we do not change it here.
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

        // Server config values are always enforced, even if the client did
        // not send the config block at all or sent it invalid. Otherwise,
        // omitting the block would bypass the enforcement that applies with
        // "config": {}. An invalid shape is reported with the same error
        // that apply() would give.
        $current = self::mapToArray($requested['config'] ?? null, allowEmptyList: false);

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

        // Server values are always validated, even if the client did not
        // send htmlPolicy or sent it invalid. An invalid cap is a deployment
        // error and must not silently pass just because it did not happen
        // to apply.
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

        $restricted = false;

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
                $restricted = true;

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

        // Written back only on an actual restriction. Otherwise an empty
        // JSON object {} would turn into an empty array [] and apply()
        // would reject a valid htmlPolicy:{} as an invalid shape.
        if ($restricted) {
            $requested['htmlPolicy'] = $current;
        }

        return $requested;
    }

    /**
     * The cap's allowedTags is validated strictly (an invalid cap is a
     * deployment error), but it also accepts Texy's native shapes — the
     * list item `'strong'` and the global key `'*'` — because the cap has
     * the same shape as the instance configuration and the host may copy
     * it from there. The shapes are then normalized as in extract() (list
     * to map, `'*'` dissolved into the tags) so that the intersection with
     * the client map compares like with like.
     *
     * @return array<string, bool|string|list<string>>|bool
     */
    private static function serverTags(mixed $value): array|bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value instanceof \stdClass) {
            $value = get_object_vars($value);
        }

        if (!is_array($value)) {
            throw new \InvalidArgumentException(
                'Server config "htmlPolicy.allowedTags" must be a boolean or object.',
            );
        }

        foreach ($value as $tag => $attributes) {
            if (is_int($tag)) {
                // List shape: the value is a tag name without attributes.
                if (
                    !is_string($attributes)
                    || ($attributes !== '*'
                        && preg_match(TexyConfigRules::TAG_NAME_PATTERN, $attributes) !== 1)
                ) {
                    throw new \InvalidArgumentException(
                        'Server config "htmlPolicy.allowedTags" keys must be HTML tag names.',
                    );
                }

                continue;
            }

            if (
                $tag !== '*'
                && preg_match(TexyConfigRules::TAG_NAME_PATTERN, $tag) !== 1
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

        return ConfigExtractor::normalizeAllowedTags($value);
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

        // Tag names are compared case-insensitively (as in Texy and in
        // HTML). The spelling the client sent remains in the result.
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
     * Groups tags by lowercase name. Proceeds as Texy does: a key written
     * exactly in lowercase takes precedence, otherwise the first one wins.
     * Non-string keys are skipped (`ConfigApplier` rejects them later).
     *
     * @param array<mixed, mixed> $tags
     *
     * @return array<string, array{string, mixed}> lowercase name => [original key, value]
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
     * Intersection of one tag's attributes (client × server).
     *
     * Texy 4 reads a tag's value as follows (`HtmlPolicy::getAllowedAttrs()`):
     *  - `true` = any attributes,
     *  - a list = only the listed attributes,
     *  - anything else (`false`, `''`, another string) = the tag is allowed,
     *    but without attributes.
     *
     * The result never allows more than the client wanted, nor more than
     * the server permits.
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
            // The client itself wants no attributes; nothing is broadened.
            return self::attributeValue($requested);
        }

        if (!is_array($server)) {
            // The server does not allow attributes.
            return self::attributeValue($server);
        }

        // Attribute names are compared case-insensitively (as in Texy);
        // kept items retain the client's spelling.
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

        // The remaining keys (typography, hyphenation, headingIds,
        // mergeLines) are boolean — just as strictly as for the client in
        // apply(). A number 0/1 would otherwise silently pass and apply()
        // would reject the enforced value as a client error.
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
     * A value in a place where an object/map is expected. A JSON object
     * keeps its identity from decoding (stdClass) so that it is not
     * confused with a list even with numeric keys; here it is converted to
     * an array. An empty array `[]` is an empty map — except where the
     * contract's main blocks are read (`$allowEmptyList = false`), where
     * `[]` is not an object, matching ConfigApplier. A non-empty list or
     * any other type is not a map (null).
     *
     * @return array<mixed, mixed>|null
     */
    private static function mapToArray(mixed $value, bool $allowEmptyList = true): ?array
    {
        if ($value instanceof \stdClass) {
            return get_object_vars($value);
        }

        if (is_array($value) && (($allowEmptyList && $value === []) || !array_is_list($value))) {
            return $value;
        }

        return null;
    }
}
