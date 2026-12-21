<?php

declare(strict_types=1);

namespace Texyla;

use Texy\Texy;

/**
 * Extrakce serializovatelné konfigurace z Texy instance (pro atributy textarey).

 * Nepřenáší se `htmlOutput.imageBasePath` (cesta na serverovém disku),
 * `config.emoticons` (mapa žije v serverovém souboru
 * texyla-emoticons.json, viz Config::loadEmoticons()), closure
 * (`config.linkResolver` a spol., renderery) ani vlastní syntaxe.
 *
 * Interní třída. Veřejné rozhraní je fasáda {@see Config}.
 *
 * @internal
 */
final class ConfigExtractor
{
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
        $warnings = [];

        return [
            'allowedSyntax' => self::extractAllowedSyntax(
                $texy->allowedSyntax,
                $warnings,
            ),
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
                'allowedTags' => self::ensureObject($texy->htmlPolicy->allowedTags),
                'allowedClasses' => $texy->htmlPolicy->allowedClasses,
                'allowedStyles' => $texy->htmlPolicy->allowedStyles,
            ],
            'urlPolicy' => [
                'linkPattern' => $texy->urlPolicy->linkPattern,
                'imagePattern' => $texy->urlPolicy->imagePattern,
            ],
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
     * Převede asociativní pole syntaxí na seznam pouze povolených (true).
     * Uživatelské syntaxe (mimo valid-syntax-keys.json) vyfiltruje
     * a zaznamená do warnings.
     *
     * @param array<string, bool> $allowedSyntax
     * @param list<array{code: string, message: string, syntax: string}> $warnings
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
