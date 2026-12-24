<?php

declare(strict_types=1);

namespace Texyla;

use Texy\HeadingBalancing;
use Texy\Texy;

/**
 * Applying client configuration to a Texy instance, with validation and
 * error reporting.
 *
 * Internal class. The public interface is the {@see Config} facade.
 *
 * @internal
 */
final class ConfigApplier
{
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
        $messages = [
            'error' => [],
            'warning' => [],
        ];

        // Safe default settings. All existing keys of the instance are
        // kept at false: a custom syntax of the host that is not in the
        // configuration must remain disabled — Texy treats a missing key
        // as an allowed syntax.
        $disabledSyntaxes = self::createDefaultDisabledSyntaxes();

        foreach ($texy->allowedSyntax as $name => $_enabled) {
            $disabledSyntaxes[$name] = false;
        }

        $texy->allowedSyntax = $disabledSyntaxes;
        $texy->htmlPolicy->allowedTags = false;
        $texy->htmlPolicy->allowedClasses = false;
        $texy->htmlPolicy->allowedStyles = false;
        // No scheme allowed until the client names some: in the contract
        // a missing block or an empty scheme list means "all schemes
        // forbidden" (the opposite of Texy, where a null pattern means
        // no restriction).
        $texy->urlPolicy->linkPattern = UrlPolicyRules::NO_SCHEME_PATTERN;
        $texy->urlPolicy->imagePattern = UrlPolicyRules::NO_SCHEME_PATTERN;

        $knownOptions = [
            'allowedSyntax',
            'config',
            'htmlPolicy',
            'urlPolicy',
            'htmlOutput',
        ];

        foreach ($config as $key => $_value) {
            if (!in_array($key, $knownOptions, true)) {
                ConfigMessages::addWarning(
                    $messages,
                    'UNKNOWN_CONFIG_OPTION',
                    sprintf('Unknown configuration option "%s" was ignored.', $key),
                    ['option' => $key],
                );
            }
        }

        if (array_key_exists('allowedSyntax', $config)) {
            self::applyAllowedSyntax(
                $texy,
                $config['allowedSyntax'],
                $messages,
            );
        }

        if (array_key_exists('config', $config)) {
            self::applyTexyConfig(
                $texy,
                $config['config'],
                $messages,
            );
        }

        if (array_key_exists('htmlPolicy', $config)) {
            self::applyHtmlPolicy(
                $texy,
                $config['htmlPolicy'],
                $messages,
            );
        }

        if (array_key_exists('urlPolicy', $config)) {
            self::applyUrlPolicy(
                $texy,
                $config['urlPolicy'],
                $messages,
            );
        }

        if (array_key_exists('htmlOutput', $config)) {
            self::applyHtmlOutput(
                $texy,
                $config['htmlOutput'],
                $messages,
            );
        }

        return $messages;
    }


    /**
     * A value in a place where the contract expects an object/map.
     *
     * A JSON object keeps its identity from decoding (stdClass) so that it
     * is not confused with a list — even when it has numeric keys
     * (`{"0": …}`) that would form a list in a PHP array. Here it is
     * converted to an array (numeric keys become int; callers read them as
     * strings). An empty array `[]` is taken as an empty map (an explicit
     * exception, see the JS) — except for the contract's main blocks
     * (`$allowEmptyList = false`), where the JS requires an object and
     * rejects an empty array. A non-empty list or any other type is not a
     * map, and null is returned.
     *
     * @return array<mixed, mixed>|null
     */
    private static function mapToArray(mixed $value, bool $allowEmptyList = true): ?array
    {
        if ($value instanceof \stdClass) {
            return get_object_vars($value);
        }

        if (is_array($value) && (!array_is_list($value) || ($allowEmptyList && $value === []))) {
            return $value;
        }

        return null;
    }

    /**
     * @return array<string, false>
     */
    private static function createDefaultDisabledSyntaxes(): array
    {
        $result = [];

        foreach (ConfigLoader::loadValidSyntaxKeys() as $name) {
            $result[$name] = false;
        }

        return $result;
    }

    /**
     * @param mixed $value
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     */
    private static function applyAllowedSyntax(
        Texy $texy,
        mixed $value,
        array &$messages,
    ): void {
        if (!is_array($value) || !array_is_list($value)) {
            ConfigMessages::addError(
                $messages,
                'INVALID_ALLOWED_SYNTAX',
                'allowedSyntax must be a list of strings.',
            );

            return;
        }

        $validKeys = ConfigLoader::loadValidSyntaxKeys();

        foreach ($value as $name) {
            if (!is_string($name)) {
                ConfigMessages::addError(
                    $messages,
                    'INVALID_ALLOWED_SYNTAX_ITEM',
                    'allowedSyntax must contain only strings.',
                );

                continue;
            }

            if (!in_array($name, $validKeys, true)) {
                ConfigMessages::addWarning(
                    $messages,
                    'UNKNOWN_SYNTAX',
                    sprintf('Unknown syntax "%s" was ignored.', $name),
                    ['syntax' => $name],
                );

                continue;
            }

            $texy->allowedSyntax[$name] = true;
        }
    }

    /**
     * @param mixed $value
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     */
    private static function applyTexyConfig(
        Texy $texy,
        mixed $value,
        array &$messages,
    ): void {
        $value = self::mapToArray($value, allowEmptyList: false);
        if ($value === null) {
            ConfigMessages::addError(
                $messages,
                'INVALID_TEXY_CONFIG',
                'config must be an object.',
            );

            return;
        }

        $knownOptions = TexyConfigRules::TEXY_CONFIG_KEYS;

        // locales must take effect before locale is validated,
        // regardless of the key order in the JSON.
        if (array_key_exists('locales', $value)) {
            $locales = $value['locales'];
            unset($value['locales']);
            $value = ['locales' => $locales] + $value;
        }

        foreach ($value as $key => $optionValue) {
            if (!is_string($key) || !in_array($key, $knownOptions, true)) {
                ConfigMessages::addWarning(
                    $messages,
                    'UNKNOWN_TEXY_CONFIG_OPTION',
                    sprintf('Unknown config option "%s" was ignored.', (string) $key),
                    ['option' => (string) $key],
                );

                continue;
            }

            if (in_array($key, [
                'typography',
                'hyphenation',
                'headingIds',
                'headingMoreMeansHigher',
                'mergeLines',
            ], true)) {
                if (!is_bool($optionValue)) {
                    ConfigMessages::addError(
                        $messages,
                        'INVALID_TEXY_CONFIG_VALUE',
                        sprintf('config.%s must be a boolean.', $key),
                        ['reason' => 'boolean', 'option' => $key],
                    );

                    continue;
                }

                $texy->config->$key = $optionValue;

                continue;
            }

            if (in_array($key, ['locale', 'headingIdPrefix'], true)) {
                if (!is_string($optionValue)) {
                    ConfigMessages::addError(
                        $messages,
                        'INVALID_TEXY_CONFIG_VALUE',
                        sprintf('config.%s must be a string.', $key),
                        ['reason' => 'string', 'option' => $key],
                    );

                    continue;
                }

                if ($key === 'locale' && !array_key_exists($optionValue, $texy->config->locales)) {
                    ConfigMessages::addError(
                        $messages,
                        'INVALID_TEXY_CONFIG_VALUE',
                        sprintf(
                            'config.locale must be one of: %s.',
                            implode(', ', array_map('strval', array_keys($texy->config->locales))),
                        ),
                        ['reason' => 'locale', 'locales' => implode(', ', array_map('strval', array_keys($texy->config->locales)))],
                    );

                    continue;
                }


                $texy->config->$key = $optionValue;

                continue;
            }

            if ($key === 'locales') {
                $locales = self::validateLocales($optionValue, $messages);

                if ($locales !== null) {
                    // The effective locale after applying the whole block: the value
                    // from the block, otherwise the current one. A map without it
                    // would crash Texy's validation when rendering (a 500 instead of a
                    // client error), so such a map is not applied.
                    $effectiveLocale = $value['locale'] ?? $texy->config->locale;

                    if (!is_string($effectiveLocale) || !array_key_exists($effectiveLocale, $locales)) {
                        ConfigMessages::addError(
                            $messages,
                            'INVALID_TEXY_CONFIG_VALUE',
                            'config.locales must contain the effective config.locale.',
                            ['reason' => 'locales_locale', 'option' => 'locales'],
                        );
                    } else {
                        $texy->config->locales = $locales;
                    }
                }

                continue;
            }

            if ($key === 'headingBalancing') {
                $balancing = match ($optionValue) {
                    'dynamic' => HeadingBalancing::Dynamic,
                    'fixed' => HeadingBalancing::Fixed,
                    default => null,
                };

                if ($balancing === null) {
                    ConfigMessages::addError(
                        $messages,
                        'INVALID_TEXY_CONFIG_VALUE',
                        'config.headingBalancing must be "dynamic" or "fixed".',
                        ['reason' => 'enum', 'option' => 'headingBalancing', 'values' => 'dynamic, fixed'],
                    );

                    continue;
                }

                $texy->config->headingBalancing = $balancing;

                continue;
            }

            if ($key === 'headingTop') {
                if (!is_int($optionValue) || $optionValue < 1 || $optionValue > 6) {
                    ConfigMessages::addError(
                        $messages,
                        'INVALID_TEXY_CONFIG_VALUE',
                        'config.headingTop must be an integer between 1 and 6.',
                        ['reason' => 'range', 'option' => 'headingTop', 'min' => 1, 'max' => 6],
                    );
                    continue;
                }
                $texy->config->headingTop = $optionValue;
                continue;
            }

            if (
                !is_int($optionValue)
                || $optionValue < TexyConfigRules::MIN_HYPHENATION_WORD_LIMIT
                || $optionValue > TexyConfigRules::MAX_HYPHENATION_WORD_LIMIT
            ) {
                ConfigMessages::addError(
                    $messages,
                    'INVALID_TEXY_CONFIG_VALUE',
                    sprintf(
                        'config.hyphenationWordLimit must be an integer between %d and %d.',
                        TexyConfigRules::MIN_HYPHENATION_WORD_LIMIT,
                        TexyConfigRules::MAX_HYPHENATION_WORD_LIMIT,
                    ),
                    [
                        'reason' => 'range',
                        'option' => 'hyphenationWordLimit',
                        'min' => TexyConfigRules::MIN_HYPHENATION_WORD_LIMIT,
                        'max' => TexyConfigRules::MAX_HYPHENATION_WORD_LIMIT,
                    ],
                );

                continue;
            }

            $texy->config->hyphenationWordLimit = $optionValue;

        }
    }

    /**
     * @param mixed $value
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     */
    private static function applyHtmlPolicy(
        Texy $texy,
        mixed $value,
        array &$messages,
    ): void {
        $value = self::mapToArray($value, allowEmptyList: false);
        if ($value === null) {
            ConfigMessages::addError(
                $messages,
                'INVALID_HTML_POLICY',
                'htmlPolicy must be an object.',
            );

            return;
        }

        $knownOptions = [
            'allowedTags',
            'allowedClasses',
            'allowedStyles',
        ];

        foreach ($value as $key => $optionValue) {
            if (!is_string($key) || !in_array($key, $knownOptions, true)) {
                ConfigMessages::addWarning(
                    $messages,
                    'UNKNOWN_HTML_POLICY_OPTION',
                    sprintf('Unknown htmlPolicy option "%s" was ignored.', (string) $key),
                    ['option' => (string) $key],
                );

                continue;
            }

            if ($key === 'allowedTags') {
                if (is_bool($optionValue)) {
                    $texy->htmlPolicy->allowedTags = $optionValue;
                } elseif (($tags = self::mapToArray($optionValue)) !== null) {
                    // An object is a map of tags (even with numeric keys, which then
                    // fail as tag names); an empty array [] is taken as an empty map
                    // (an explicit exception).
                    $texy->htmlPolicy->allowedTags = self::validateAllowedTags(
                        $tags,
                        $messages,
                    );
                } else {
                    ConfigMessages::addError(
                        $messages,
                        'INVALID_HTML_POLICY_VALUE',
                        'htmlPolicy.allowedTags must be a boolean or object.',
                        ['reason' => 'allowed_tags'],
                    );
                }

                continue;
            }

            if (is_bool($optionValue)) {
                if ($key === 'allowedClasses') {
                    $texy->htmlPolicy->allowedClasses = $optionValue;
                } else {
                    $texy->htmlPolicy->allowedStyles = $optionValue;
                }

                continue;
            }

            if (!is_array($optionValue)) {
                ConfigMessages::addError(
                    $messages,
                    'INVALID_HTML_POLICY_VALUE',
                    sprintf(
                        'htmlPolicy.%s must be a boolean or array.',
                        $key,
                    ),
                    ['reason' => 'bool_or_array', 'option' => $key],
                );

                continue;
            }

            $validated = self::validateStringList(
                $optionValue,
                'htmlPolicy.' . $key,
                $messages,
            );

            if ($key === 'allowedClasses') {
                $texy->htmlPolicy->allowedClasses = $validated;
            } else {
                $texy->htmlPolicy->allowedStyles = $validated;
            }
        }
    }

    /**
     * Applies the URL policy to the shared `$texy->urlPolicy` instance
     * (the same instance that `htmlPolicy` and the renderer also hold).
     *
     * The contract carries scheme lists, never a pattern
     * ({@see UrlPolicyRules}): the list is validated against the shared
     * registry and the pattern Texy runs is built here from it. A value
     * that is not a list of registry schemes is a structural error and
     * leaves the safe default (no scheme allowed) in place.
     *
     * @param mixed $value
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     */
    private static function applyUrlPolicy(
        Texy $texy,
        mixed $value,
        array &$messages,
    ): void {
        $value = self::mapToArray($value, allowEmptyList: false);
        if ($value === null) {
            ConfigMessages::addError(
                $messages,
                'INVALID_URL_POLICY',
                'urlPolicy must be an object.',
            );

            return;
        }

        foreach ($value as $key => $optionValue) {
            if (!in_array($key, ['linkSchemes', 'imageSchemes'], true)) {
                ConfigMessages::addWarning(
                    $messages,
                    'UNKNOWN_URL_POLICY_OPTION',
                    sprintf('Unknown urlPolicy option "%s" was ignored.', (string) $key),
                    ['option' => (string) $key],
                );

                continue;
            }

            $kind = $key === 'linkSchemes' ? 'link' : 'image';
            $schemes = UrlPolicyRules::validateSchemeList($optionValue, $kind);

            if ($schemes === null) {
                ConfigMessages::addError(
                    $messages,
                    'INVALID_URL_POLICY_VALUE',
                    sprintf(
                        'urlPolicy.%s must be a list of schemes from the url-schemes registry.',
                        $key,
                    ),
                    ['reason' => 'scheme_list', 'option' => $key],
                );

                continue;
            }

            $property = $key === 'linkSchemes' ? 'linkPattern' : 'imagePattern';
            $texy->urlPolicy->$property = UrlPolicyRules::buildPattern($schemes, $kind);
        }
    }

    /**
     * Applies the htmlOutput block. `imageBasePath` is not transferred —
     * if the client sends it, it is an unknown option and is ignored with
     * a warning.
     *
     * @param mixed $value
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     */
    private static function applyHtmlOutput(
        Texy $texy,
        mixed $value,
        array &$messages,
    ): void {
        $value = self::mapToArray($value, allowEmptyList: false);
        if ($value === null) {
            ConfigMessages::addError(
                $messages,
                'INVALID_HTML_OUTPUT',
                'htmlOutput must be an object.',
            );

            return;
        }

        foreach ($value as $key => $optionValue) {
            if (!is_string($key) || !in_array($key, TexyConfigRules::HTML_OUTPUT_KEYS, true)) {
                ConfigMessages::addWarning(
                    $messages,
                    'UNKNOWN_HTML_OUTPUT_OPTION',
                    sprintf('Unknown htmlOutput option "%s" was ignored.', (string) $key),
                    ['option' => (string) $key],
                );

                continue;
            }

            if (in_array($key, [
                'indent',
                'obfuscateEmail',
                'shortenUrls',
                'passHtmlComments',
                'linkNoFollow',
            ], true)) {
                if (!is_bool($optionValue)) {
                    self::htmlOutputError($messages, $key, 'boolean', sprintf('htmlOutput.%s must be a boolean.', $key));
                    continue;
                }

                $texy->htmlOutput->$key = $optionValue;
                continue;
            }

            if ($key === 'baseIndent' || $key === 'lineWrap') {
                if (!is_int($optionValue)) {
                    self::htmlOutputError($messages, $key, 'integer', sprintf('htmlOutput.%s must be an integer.', $key));
                    continue;
                }

                // baseIndent: Texyla's own limit, inspired by Texy's MaxIndent;
                // protection of the endpoint against allocating a huge string
                // of tabs (it is not Texy's upper limit).
                // lineWrap: only the safe integer range, so that PHP and JS
                // accept the same set of numbers; the value itself carries no
                // allocation risk (a large width just means "do not wrap", and
                // a negative one disables wrapping).
                [$min, $max] = $key === 'baseIndent'
                    ? [TexyConfigRules::MIN_BASE_INDENT, TexyConfigRules::MAX_BASE_INDENT]
                    : [-TexyConfigRules::MAX_SAFE_INTEGER, TexyConfigRules::MAX_SAFE_INTEGER];

                if ($optionValue < $min || $optionValue > $max) {
                    ConfigMessages::addError(
                        $messages,
                        'INVALID_HTML_OUTPUT_VALUE',
                        sprintf(
                            'htmlOutput.%s must be an integer between %d and %d.',
                            $key,
                            $min,
                            $max,
                        ),
                        ['reason' => 'range', 'option' => $key, 'min' => $min, 'max' => $max],
                    );
                    continue;
                }

                $texy->htmlOutput->$key = $optionValue;
                continue;
            }

            if ($key === 'preserveSpaces') {
                $tags = self::validateTagList($optionValue, $key, $messages);

                if ($tags !== null) {
                    $texy->htmlOutput->preserveSpaces = $tags;
                }

                continue;
            }

            if ($key === 'imageParagraphTag' || $key === 'figureTag') {
                if (!is_string($optionValue) || preg_match(TexyConfigRules::TAG_NAME_PATTERN, $optionValue) !== 1) {
                    self::htmlOutputError($messages, $key, 'tag', sprintf('htmlOutput.%s must be an HTML tag name.', $key));
                    continue;
                }

                $texy->htmlOutput->$key = $optionValue;
                continue;
            }

            if (in_array($key, [
                'emoticonClass',
                'figureClass',
                'imageBaseUrl',
                'linkBaseUrl',
            ], true)) {
                if ($optionValue !== null && !is_string($optionValue)) {
                    self::htmlOutputError($messages, $key, 'nullable_string', sprintf('htmlOutput.%s must be a string or null.', $key));
                    continue;
                }

                $texy->htmlOutput->$key = $optionValue;
                continue;
            }

            if ($key === 'phraseTags') {
                $tags = self::validatePhraseTags($optionValue, $messages);

                if ($tags !== null) {
                    $texy->htmlOutput->phraseTags = $tags;
                }

                continue;
            }

            // Class maps: textAlignClasses, verticalAlignClasses,
            // floatClasses, horizontalRuleClasses.
            $knownKeys = match ($key) {
                'textAlignClasses' => ['left', 'right', 'center', 'justify'],
                'verticalAlignClasses' => ['top', 'middle', 'bottom'],
                'floatClasses' => ['left', 'right'],
                default => null,
            };

            $map = self::validateStringMap(
                $optionValue,
                'htmlOutput.' . $key,
                'INVALID_HTML_OUTPUT_VALUE',
                $key,
                true,
                $messages,
                $knownKeys,
            );

            if ($map !== null) {
                // Class maps have a fixed shape in Texy; a missing key means the
                // same as null (the renderer reads via ?? null).
                match ($key) {
                    'textAlignClasses' => $texy->htmlOutput->textAlignClasses = [
                        'left' => $map['left'] ?? null,
                        'right' => $map['right'] ?? null,
                        'center' => $map['center'] ?? null,
                        'justify' => $map['justify'] ?? null,
                    ],
                    'verticalAlignClasses' => $texy->htmlOutput->verticalAlignClasses = [
                        'top' => $map['top'] ?? null,
                        'middle' => $map['middle'] ?? null,
                        'bottom' => $map['bottom'] ?? null,
                    ],
                    'floatClasses' => $texy->htmlOutput->floatClasses = [
                        'left' => $map['left'] ?? null,
                        'right' => $map['right'] ?? null,
                    ],
                    default => $texy->htmlOutput->horizontalRuleClasses = $map,
                };
            }
        }
    }

    /**
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     */
    private static function htmlOutputError(
        array &$messages,
        string $option,
        string $reason,
        string $message,
    ): void {
        ConfigMessages::addError(
            $messages,
            'INVALID_HTML_OUTPUT_VALUE',
            $message,
            ['reason' => $reason, 'option' => $option],
        );
    }

    /**
     * Validates a list of tag names.
     *
     * @param mixed $value
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     *
     * @return list<string>|null
     */
    private static function validateTagList(
        mixed $value,
        string $option,
        array &$messages,
    ): ?array {
        if (!is_array($value) || !array_is_list($value)) {
            self::htmlOutputError($messages, $option, 'list', sprintf('htmlOutput.%s must be a list of tag names.', $option));

            return null;
        }

        $result = [];

        foreach ($value as $item) {
            if (!is_string($item) || preg_match(TexyConfigRules::TAG_NAME_PATTERN, $item) !== 1) {
                self::htmlOutputError($messages, $option, 'tag', sprintf('htmlOutput.%s must contain only HTML tag names.', $option));

                return null;
            }

            $result[] = $item;
        }

        return $result;
    }

    /**
     * Validates the phraseTags map: known phrase key → tag name.
     *
     * @param mixed $value
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     *
     * @return array<string, string>|null
     */
    private static function validatePhraseTags(
        mixed $value,
        array &$messages,
    ): ?array {
        $value = self::mapToArray($value);
        if ($value === null) {
            self::htmlOutputError($messages, 'phraseTags', 'map', 'htmlOutput.phraseTags must be an object.');

            return null;
        }

        $knownKeys = [
            'strong',
            'emphasis',
            'strong-emphasis',
            'inserted',
            'deleted',
            'superscript',
            'subscript',
            'span',
            'abbreviation',
            'quote',
            'code',
        ];

        $result = [];

        foreach ($value as $phrase => $tag) {
            $phrase = (string) $phrase;

            if (!in_array($phrase, $knownKeys, true)) {
                ConfigMessages::addWarning(
                    $messages,
                    'UNKNOWN_HTML_OUTPUT_OPTION',
                    sprintf('Unknown htmlOutput.phraseTags key "%s" was ignored.', $phrase),
                    ['option' => 'phraseTags.' . $phrase],
                );

                continue;
            }

            if (!is_string($tag) || preg_match(TexyConfigRules::TAG_NAME_PATTERN, $tag) !== 1) {
                self::htmlOutputError(
                    $messages,
                    'phraseTags',
                    'tag',
                    sprintf('htmlOutput.phraseTags.%s must be an HTML tag name.', $phrase),
                );

                return null;
            }

            $result[$phrase] = $tag;
        }

        return $result;
    }

    /**
     * Validates a string → string map (possibly null).
     *
     * An invalid item means an error and the whole map is not applied, so
     * that no half-adopted state arises. An unknown key from $knownKeys is
     * only ignored with a warning.
     *
     * @param mixed $value
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     * @param list<string>|null $knownKeys
     *
     * @return array<string, ?string>|null
     */
    private static function validateStringMap(
        mixed $value,
        string $path,
        string $errorCode,
        string $option,
        bool $nullable,
        array &$messages,
        ?array $knownKeys = null,
    ): ?array {
        $value = self::mapToArray($value);
        if ($value === null) {
            ConfigMessages::addError(
                $messages,
                $errorCode,
                sprintf('%s must be an object.', $path),
                ['reason' => 'map', 'option' => $option],
            );

            return null;
        }

        $result = [];

        foreach ($value as $mapKey => $mapValue) {
            // A numeric key from a JSON object becomes an int in a PHP
            // array; for maps it is still the same key.
            $mapKey = (string) $mapKey;

            if ($knownKeys !== null && !in_array($mapKey, $knownKeys, true)) {
                ConfigMessages::addWarning(
                    $messages,
                    'UNKNOWN_HTML_OUTPUT_OPTION',
                    sprintf('Unknown %s key "%s" was ignored.', $path, $mapKey),
                    ['option' => $option . '.' . $mapKey],
                );

                continue;
            }

            if (
                $mapKey === ''
                || (!is_string($mapValue) && !($nullable && $mapValue === null))
            ) {
                ConfigMessages::addError(
                    $messages,
                    $errorCode,
                    sprintf(
                        '%s must map non-empty strings to %s.',
                        $path,
                        $nullable ? 'strings or null' : 'strings',
                    ),
                    ['reason' => 'map', 'option' => $option],
                );

                return null;
            }

            $result[$mapKey] = $mapValue;
        }

        return $result;
    }

    /**
     * Validates the locales map: locale → {quotes: 4 strings, oneLetterWords?}.
     *
     * @param mixed $value
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     *
     * @return array<string, array{quotes: list<string>, oneLetterWords?: string}>|null
     */
    private static function validateLocales(
        mixed $value,
        array &$messages,
    ): ?array {
        $value = self::mapToArray($value);
        if ($value === null) {
            ConfigMessages::addError(
                $messages,
                'INVALID_TEXY_CONFIG_VALUE',
                'config.locales must be an object.',
                ['reason' => 'locales', 'option' => 'locales'],
            );

            return null;
        }

        $result = [];

        foreach ($value as $locale => $definition) {
            // A numeric key from a JSON object becomes an int in a PHP
            // array; for the map it is still the same locale name.
            $locale = (string) $locale;
            $definition = self::mapToArray($definition);

            if ($locale === '' || $definition === null) {
                self::localesError($messages);

                return null;
            }

            foreach (array_keys($definition) as $definitionKey) {
                if (!in_array($definitionKey, ['quotes', 'oneLetterWords'], true)) {
                    ConfigMessages::addWarning(
                        $messages,
                        'UNKNOWN_TEXY_CONFIG_OPTION',
                        sprintf(
                            'Unknown config.locales.%s option "%s" was ignored.',
                            $locale,
                            (string) $definitionKey,
                        ),
                        ['option' => 'locales.' . $locale . '.' . (string) $definitionKey],
                    );

                    unset($definition[$definitionKey]);
                }
            }

            $quotes = $definition['quotes'] ?? null;

            if (!is_array($quotes) || !array_is_list($quotes) || count($quotes) !== 4) {
                self::localesError($messages);

                return null;
            }

            $quoteList = [];

            foreach ($quotes as $quote) {
                if (!is_string($quote)) {
                    self::localesError($messages);

                    return null;
                }

                $quoteList[] = $quote;
            }

            $entry = ['quotes' => $quoteList];

            if (array_key_exists('oneLetterWords', $definition)) {
                if (!is_string($definition['oneLetterWords'])) {
                    self::localesError($messages);

                    return null;
                }

                $entry['oneLetterWords'] = $definition['oneLetterWords'];
            }

            $result[$locale] = $entry;
        }

        return $result;
    }

    /**
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     */
    private static function localesError(array &$messages): void
    {
        ConfigMessages::addError(
            $messages,
            'INVALID_TEXY_CONFIG_VALUE',
            'config.locales must map locale names to objects with a list of four quotes and optional oneLetterWords.',
            ['reason' => 'locales', 'option' => 'locales'],
        );
    }

    /**
     * @param array<mixed, mixed> $value
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     *
     * @return array<array<int, string>|bool|string>
     */
    private static function validateAllowedTags(
        array $value,
        array &$messages,
    ): array {
        $result = [];

        foreach ($value as $tag => $attrs) {
            if (
                !is_string($tag)
                || preg_match(TexyConfigRules::TAG_NAME_PATTERN, $tag) !== 1
            ) {
                ConfigMessages::addError(
                    $messages,
                    'INVALID_HTML_POLICY_TAG',
                    'htmlPolicy.allowedTags keys must be HTML tag names.',
                );

                continue;
            }

            if (is_bool($attrs) || is_string($attrs)) {
                $result[$tag] = $attrs;

                continue;
            }

            if (!is_array($attrs) || !array_is_list($attrs)) {
                ConfigMessages::addError(
                    $messages,
                    'INVALID_HTML_POLICY_TAG_VALUE',
                    sprintf(
                        'htmlPolicy.allowedTags["%s"] must be a boolean, string, or list of strings.',
                        $tag,
                    ),
                    ['tag' => $tag],
                );

                continue;
            }

            $list = [];

            foreach ($attrs as $attr) {
                if (!is_string($attr)) {
                    ConfigMessages::addError(
                        $messages,
                        'INVALID_HTML_POLICY_ATTRIBUTE',
                        sprintf(
                            'htmlPolicy.allowedTags["%s"] must contain only strings.',
                            $tag,
                        ),
                        ['tag' => $tag],
                    );

                    continue;
                }

                $list[] = $attr;
            }

            $result[$tag] = $list;
        }

        return $result;
    }

    /**
     * @param array<mixed, mixed> $value
     * @param array{
     *     error: list<array{code: string, message: string, params?: array<string, int|string>}>,
     *     warning: list<array{code: string, message: string, params?: array<string, int|string>}>
     * } $messages
     *
     * @return list<string>
     */
    private static function validateStringList(
        array $value,
        string $path,
        array &$messages,
    ): array {
        $result = [];

        foreach ($value as $item) {
            if (!is_string($item)) {
                ConfigMessages::addError(
                    $messages,
                    'INVALID_HTML_POLICY_ITEM',
                    sprintf('%s must contain only strings.', $path),
                    ['path' => $path],
                );

                continue;
            }

            $result[] = $item;
        }

        return $result;
    }
}
