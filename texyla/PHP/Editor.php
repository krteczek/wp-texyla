<?php

declare(strict_types=1);

namespace Texyla;

use Texy\Texy;

/**
 * Prepares HTML attributes for the textarea.
 */
final class Editor
{
    /**
     * Returns a map of HTML attribute → value.
     *
     * All values are escaped for the HTML attribute context.
     *
     * @param array<string, mixed>|null $toolbar optional map from the published
     *     toolbar.json
     * @param int|null $maxBytes database field size in bytes for the counter
     *     in the editor; null hides the counter
     * @param list<string>|null $languages language codes offered by the
     *     language switch, in switch order (for example `['cs', 'en', 'de']`);
     *     null or an empty list omits the attribute and the editor falls back
     *     to the published `lang/index.json`
     *
     * @return array<string, string>
     */
    public function getAttributes(
        Texy $texy,
        string $endpoint,
        string $theme = 'classic',
        string $assetsBaseUrl = 'texyla',
        ?string $assetsVersion = null,
        ?string $language = null,
        bool $languageSwitch = false,
        ?array $toolbar = null,
        ?int $maxBytes = null,
        ?array $languages = null,
    ): array {
        $config = Config::extract($texy);

        $attributes = [
            'data-texyla' => '1',
            'data-texyla-config' => $this->escapeAttribute(Config::toJson($config)),
            'data-endpoint' => $this->escapeAttribute($endpoint),
            'data-theme' => $this->escapeAttribute($theme),
            'data-assets-base' => $this->escapeAttribute($assetsBaseUrl),
        ];

        // Optional toolbar map from the published toolbar.json.
        if ($toolbar !== null) {
            $attributes['data-texyla-toolbar'] = $this->escapeAttribute(
                $this->encodeToolbar($toolbar),
            );
        }

        // The asset version prevents the browser from using a stale cached theme.
        if ($assetsVersion !== null && $assetsVersion !== '') {
            $attributes['data-assets-version'] = $this->escapeAttribute($assetsVersion);
        }

        // Editor interface language. Unrelated to Texy's typographic `locale`.
        // Without the attribute, the JS uses the library's default language.
        if ($language !== null && trim($language) !== '') {
            $attributes['data-lang'] = $this->escapeAttribute($this->normalizeLanguage($language));
        }

        if ($languageSwitch) {
            $attributes['data-lang-switch'] = '1';
        }

        // Languages offered by the switch. The host application knows best
        // which language packs lie on the site, including manually added
        // ones; without the attribute, the editor reads lang/index.json.
        if ($languages !== null && $languages !== []) {
            $attributes['data-lang-list'] = $this->escapeAttribute(
                implode(',', $this->normalizeLanguages($languages)),
            );
        }

        // Database field size for the byte counter in the editor.
        // Purely client-side information; the endpoint does not need it.
        if ($maxBytes !== null) {
            if ($maxBytes < 1) {
                throw new \InvalidArgumentException(
                    'Max bytes must be a positive integer.',
                );
            }

            $attributes['data-texyla-max-bytes'] = (string) $maxBytes;
        }

        return $attributes;
    }

    private function normalizeLanguage(string $language): string
    {
        $normalized = strtolower(trim($language));

        if (preg_match('/^[a-z]{2,3}$/', $normalized) !== 1) {
            throw new \InvalidArgumentException(
                'Language must be a 2–3 letter code, for example "cs" or "en".',
            );
        }

        return $normalized;
    }

    /**
     * Validates every code like `$language` and removes duplicates,
     * keeping the order of first occurrences.
     *
     * @param list<string> $languages
     *
     * @return list<string>
     */
    private function normalizeLanguages(array $languages): array
    {
        $normalized = [];

        foreach ($languages as $language) {
            $code = $this->normalizeLanguage($language);
            $normalized[$code] = $code;
        }

        return array_values($normalized);
    }

    /**
     * @param array<string, mixed> $toolbar
     */
    private function encodeToolbar(array $toolbar): string
    {
        return json_encode(
            $toolbar,
            JSON_THROW_ON_ERROR
                | JSON_UNESCAPED_SLASHES
                | JSON_UNESCAPED_UNICODE
                | JSON_HEX_TAG
                | JSON_HEX_AMP
                | JSON_HEX_APOS
                | JSON_HEX_QUOT,
        );
    }

    private function escapeAttribute(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
