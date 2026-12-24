<?php

/**
 * Veřejné API pluginu WP Texy! pro statickou analýzu.
 * Skutečné implementace dodává wp-texy; tento soubor se za běhu nenačítá.
 */

namespace WpTexy {

use Texy\Texy;

final class Policy
{
    /**
     * @param array<string, bool>                   $allowedSyntax
     * @param bool|array<string, bool|list<string>> $allowedTags
     * @param bool|list<string>                     $allowedClasses
     * @param bool|list<string>                     $allowedStyles
     */
    public function __construct(
        public readonly string $id,
        public readonly array $allowedSyntax,
        public readonly bool|array $allowedTags,
        public readonly bool|array $allowedClasses = false,
        public readonly bool|array $allowedStyles = false,
        public readonly string $linkSchemes = '~https?:|mailto:~A',
        public readonly string $imageSchemes = '~https?:~A',
        public readonly int $version = 2,
        public readonly bool $linkNoFollow = true,
    ) {
    }

    public function applyTo(Texy $texy): void
    {
    }

    public function intersect(self $other): self
    {
        return $this;
    }
}

}

namespace {

    use WpTexy\Policy;

    /**
     * @param array<string, mixed> $context
     */
    function wp_texy_policy(array $context = []): Policy
    {
        return new Policy('guest', [], false);
    }

    function wp_texy_effective_policy(int $post_id, int $saver_id): Policy
    {
        return new Policy('guest', [], false);
    }

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    function wp_texy_config(array $context = []): array
    {
        return [];
    }
}
