<?php

declare(strict_types=1);

namespace Texyla;

use Texy\Texy;

/**
 * Připravuje HTML atributy pro textarea.
 */
final class Editor
{
    /**
     * Vrátí mapu HTML atribut → hodnota.
     *
     * Všechny hodnoty jsou escapované pro HTML atributový kontext.
     *
     * @param array<string, mixed>|null $toolbar volitelná mapa z publikovaného toolbar.json
     * @param int|null $maxBytes velikost databázového pole v bajtech pro počítadlo
     *     v editoru; null počítadlo nezobrazí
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
    ): array {
        $config = Config::extract($texy);

        $attributes = [
            'data-texyla' => '1',
            'data-texyla-config' => $this->escapeAttribute(Config::toJson($config)),
            'data-endpoint' => $this->escapeAttribute($endpoint),
            'data-theme' => $this->escapeAttribute($theme),
            'data-assets-base' => $this->escapeAttribute($assetsBaseUrl),
        ];

        // Volitelná mapa toolbaru z publikovaného toolbar.json.
        if ($toolbar !== null) {
            $attributes['data-texyla-toolbar'] = $this->escapeAttribute(
                $this->encodeToolbar($toolbar),
            );
        }

        // Verze assetů brání prohlížeči použít zastaralé téma z cache.
        if ($assetsVersion !== null && $assetsVersion !== '') {
            $attributes['data-assets-version'] = $this->escapeAttribute($assetsVersion);
        }

        // Jazyk rozhraní editoru. Nesouvisí s typografickým Texy `locale`.
        // Bez atributu použije JS výchozí jazyk knihovny.
        if ($language !== null && trim($language) !== '') {
            $attributes['data-lang'] = $this->escapeAttribute($this->normalizeLanguage($language));
        }

        if ($languageSwitch) {
            $attributes['data-lang-switch'] = '1';
        }

        // Velikost databázového pole pro počítadlo bajtů v editoru.
        // Čistě klientská informace, endpoint ji nepotřebuje.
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
