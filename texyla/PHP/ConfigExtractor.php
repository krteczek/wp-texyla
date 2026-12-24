<?php

declare(strict_types=1);

namespace Texyla;

use Texy\Texy;

/**
 * Extraction of the serializable configuration from a Texy instance (for
 * the textarea attributes).
 *
 * Not transferred: `htmlOutput.imageBasePath` (a path on the server disk),
 * `config.emoticons` (the map lives in the server file
 * texyla-emoticons.json, see Config::loadEmoticons()), closures
 * (`config.linkResolver` and the like, renderers) and custom syntaxes.
 *
 * Internal class. The public interface is the {@see Config} facade.
 *
 * @internal
 */
final class ConfigExtractor
{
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
        $warnings = [];
        $allowedSyntax = self::extractAllowedSyntax(
            $texy->allowedSyntax,
            $warnings,
        );
        $urlPolicy = self::extractUrlPolicy($texy, $warnings);

        return [
            'allowedSyntax' => $allowedSyntax,
            'warnings' => $warnings,
            'config' => [
                'typography' => $texy->config->typography,
                'locale' => $texy->config->locale,
                'locales' => self::ensureObject($texy->config->locales),
                'hyphenation' => $texy->config->hyphenation,
                'hyphenationWordLimit' => $texy->config->hyphenationWordLimit,
                'headingTop' => $texy->config->headingTop,
                'headingIds' => $texy->config->headingIds,
                'headingIdPrefix' => $texy->config->headingIdPrefix,
                'headingBalancing' => strtolower($texy->config->headingBalancing->name),
                'headingMoreMeansHigher' => $texy->config->headingMoreMeansHigher,
                'mergeLines' => $texy->config->mergeLines,
            ],
            'htmlPolicy' => [
                'allowedTags' => self::ensureObject(
                    self::normalizeAllowedTags($texy->htmlPolicy->allowedTags),
                ),
                'allowedClasses' => self::normalizeBooleanOrList(
                    $texy->htmlPolicy->allowedClasses,
                ),
                'allowedStyles' => self::normalizeBooleanOrList(
                    $texy->htmlPolicy->allowedStyles,
                ),
            ],
            'urlPolicy' => $urlPolicy,
            'htmlOutput' => [
                'indent' => $texy->htmlOutput->indent,
                'preserveSpaces' => $texy->htmlOutput->preserveSpaces,
                'baseIndent' => $texy->htmlOutput->baseIndent,
                'lineWrap' => $texy->htmlOutput->lineWrap,
                'textAlignClasses' => self::ensureObject($texy->htmlOutput->textAlignClasses),
                'verticalAlignClasses' => self::ensureObject($texy->htmlOutput->verticalAlignClasses),
                'floatClasses' => self::ensureObject($texy->htmlOutput->floatClasses),
                'obfuscateEmail' => $texy->htmlOutput->obfuscateEmail,
                'imageParagraphTag' => $texy->htmlOutput->imageParagraphTag,
                'shortenUrls' => $texy->htmlOutput->shortenUrls,
                'emoticonClass' => $texy->htmlOutput->emoticonClass,
                'figureTag' => $texy->htmlOutput->figureTag,
                'figureClass' => $texy->htmlOutput->figureClass,
                'horizontalRuleClasses' => self::ensureObject($texy->htmlOutput->horizontalRuleClasses),
                'passHtmlComments' => $texy->htmlOutput->passHtmlComments,
                'imageBaseUrl' => $texy->htmlOutput->imageBaseUrl,
                'linkNoFollow' => $texy->htmlOutput->linkNoFollow,
                'linkBaseUrl' => $texy->htmlOutput->linkBaseUrl,
                'phraseTags' => self::ensureObject($texy->htmlOutput->phraseTags),
            ],
        ];
    }

    private static function ensureObject(mixed $value): mixed
    {
        if (is_array($value) && $value === []) {
            return new \stdClass();
        }

        return $value;
    }

    /**
     * Converts `htmlPolicy.allowedTags` from Texy's native shape to the
     * transfer contract shape (a map of tag => bool|string|list of
     * attributes), so that extract() never produces a configuration that
     * its own validation (both JS and apply()) rejects.
     *
     * Native Texy 4 shapes (`HtmlPolicy::getAllowedAttrs()`):
     *  - `true` = any tags, `false` = none,
     *  - list item `'strong'` = a tag without attributes,
     *  - `'strong' => true` = a tag with any attributes,
     *  - `'strong' => ['class']` = only the listed attributes,
     *  - anything else (`false`, a string) = a tag without attributes,
     *  - the `'*'` key does not allow tags; its attributes additionally
     *    apply to every element (including Texy-generated ones, for
     *    modifiers).
     *
     * The contract knows neither `'*'` nor the list shape, so `'*'` is
     * dissolved into the individual tags: `'*' => true` makes every tag
     * `true`, and a list is mixed into every tag's attributes. This is
     * unfaithful only for modifiers on elements that are not in the map
     * (a generated element outside the map loses the global attributes) —
     * the opposite choice, adding all known elements to the map, would
     * allow raw HTML tags that the host did not allow.
     *
     * Duplicate names in a different spelling are merged by Texy's rule:
     * a key written exactly in lowercase takes precedence, otherwise the
     * first occurrence wins. Invalid tag names and non-string attributes
     * are dropped (Texy never uses them, and the contract rejects them).
     *
     * @param bool|array<array-key, mixed> $allowedTags
     *
     * @return bool|array<string, bool|string|list<string>>
     */
    public static function normalizeAllowedTags(bool|array $allowedTags): bool|array
    {
        if (is_bool($allowedTags)) {
            return $allowedTags;
        }

        // Lowercase name => [key spelling, value, exact key?]
        $entries = [];

        foreach ($allowedTags as $key => $value) {
            if (is_int($key)) {
                if (!is_string($value)) {
                    continue;
                }

                $name = $value;
                $entryValue = [];
                $exact = false;
            } else {
                $name = $key;
                $entryValue = $value;
                $exact = $key === strtolower($key);
            }

            $lowercase = strtolower($name);

            if (!isset($entries[$lowercase]) || ($exact && !$entries[$lowercase][2])) {
                $entries[$lowercase] = [$name, $entryValue, $exact];
            }
        }

        $global = $entries['*'][1] ?? null;
        unset($entries['*']);

        $globalAttributes = is_array($global)
            ? self::stringList($global)
            : [];

        $result = [];

        foreach ($entries as [$name, $value]) {
            if (preg_match(TexyConfigRules::TAG_NAME_PATTERN, $name) !== 1) {
                continue;
            }

            $result[$name] = self::normalizeTagAttributes(
                $value,
                $global,
                $globalAttributes,
            );
        }

        return $result;
    }

    /**
     * Attributes of a single tag after dissolving the global `'*'`.
     *
     * @param list<string> $globalAttributes
     *
     * @return bool|string|list<string>
     */
    private static function normalizeTagAttributes(
        mixed $value,
        mixed $global,
        array $globalAttributes,
    ): bool|string|array {
        if ($global === true || $value === true) {
            return true;
        }

        if (is_array($value)) {
            $attributes = self::stringList($value);

            foreach ($globalAttributes as $attribute) {
                if (!self::containsAttribute($attributes, $attribute)) {
                    $attributes[] = $attribute;
                }
            }

            return $attributes;
        }

        if ($globalAttributes !== []) {
            // The tag itself has no attributes (false/string); only the global
            // ones apply.
            return $globalAttributes;
        }

        // Without global attributes the value is transferred unchanged;
        // Texy reads an invalid type as a tag without attributes.
        return is_bool($value) || is_string($value) ? $value : [];
    }

    /**
     * @param list<string> $attributes
     */
    private static function containsAttribute(
        array $attributes,
        string $attribute,
    ): bool {
        foreach ($attributes as $existing) {
            if (strtolower($existing) === strtolower($attribute)) {
                return true;
            }
        }

        return false;
    }

    /**
     * `allowedClasses`/`allowedStyles`: the contract expects a boolean or
     * a list of strings; the host's associative array would serialize as
     * a JSON object and JS validation would reject it.
     *
     * @param bool|array<array-key, mixed> $value
     *
     * @return bool|list<string>
     */
    private static function normalizeBooleanOrList(bool|array $value): bool|array
    {
        return is_bool($value) ? $value : self::stringList($value);
    }

    /**
     * @param array<array-key, mixed> $value
     *
     * @return list<string>
     */
    private static function stringList(array $value): array
    {
        $result = [];

        foreach ($value as $item) {
            if (is_string($item)) {
                $result[] = $item;
            }
        }

        return $result;
    }

    /**
     * Converts the associative array of syntaxes to a list of only the
     * allowed ones (true). Custom syntaxes (outside valid-syntax-keys.json)
     * are filtered out and recorded in warnings.
     *
     * @param array<string, bool> $allowedSyntax
     * @param list<array{code: string, message: string, syntax?: string, option?: string, params?: array<string, string>}> $warnings
     * @return list<string>
     */
    private static function extractAllowedSyntax(
        array $allowedSyntax,
        array &$warnings,
    ): array {
        $validKeys = ConfigLoader::loadValidSyntaxKeys();
        $result = [];

        foreach ($allowedSyntax as $name => $enabled) {
            if ($enabled !== true) {
                continue;
            }

            if (in_array($name, $validKeys, true)) {
                $result[] = $name;
            } else {
                $warnings[] = [
                    'code' => 'unknown-syntax',
                    'message' => sprintf(
                        'Syntax "%s" is enabled in your Texy configuration, but Texyla does not know it. It was ignored for security reasons.',
                        $name,
                    ),
                    'syntax' => $name,
                ];
            }
        }

        return $result;
    }

    /**
     * Converts the host's URL patterns to scheme lists for the contract.
     *
     * This is the one place a pattern is parsed, on the trusted side of
     * the application. A pattern that does not convert (an exotic shape
     * or a scheme outside the registry) becomes an empty list — no
     * scheme allowed in the preview — and a warning, so the host page
     * never crashes over its own Texy configuration. A null pattern
     * (Texy's "no restriction") likewise becomes the empty list.
     *
     * @param list<array{code: string, message: string, syntax?: string, option?: string, params?: array<string, string>}> $warnings
     *
     * @return array{linkSchemes: list<string>, imageSchemes: list<string>}
     */
    private static function extractUrlPolicy(Texy $texy, array &$warnings): array
    {
        return [
            'linkSchemes' => self::extractSchemes(
                $texy->urlPolicy->linkPattern,
                'link',
                'linkSchemes',
                $warnings,
            ),
            'imageSchemes' => self::extractSchemes(
                $texy->urlPolicy->imagePattern,
                'image',
                'imageSchemes',
                $warnings,
            ),
        ];
    }

    /**
     * @param 'link'|'image' $kind
     * @param list<array{code: string, message: string, syntax?: string, option?: string, params?: array<string, string>}> $warnings
     *
     * @return list<string>
     */
    private static function extractSchemes(
        ?string $pattern,
        string $kind,
        string $option,
        array &$warnings,
    ): array {
        $schemes = UrlPolicyRules::parsePattern($pattern, $kind);

        if ($schemes !== null) {
            return $schemes;
        }

        $warnings[] = [
            'code' => 'unsupported-url-policy',
            'message' => sprintf(
                'The urlPolicy.%s pattern in your Texy configuration cannot be transferred as a scheme list. No scheme is allowed in the preview.',
                $option,
            ),
            'option' => $option,
            'params' => ['option' => $option],
        ];

        return [];
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function toJson(array $config): string
    {
        return json_encode(
            $config,
            JSON_THROW_ON_ERROR
                | JSON_UNESCAPED_SLASHES
                | JSON_UNESCAPED_UNICODE
                | JSON_HEX_TAG
                | JSON_HEX_AMP
                | JSON_HEX_APOS
                | JSON_HEX_QUOT,
        );
    }
}
