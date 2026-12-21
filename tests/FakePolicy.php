<?php

declare(strict_types=1);

namespace WpTexy;

use Texy\Texy;

/**
 * Minimální náhrada WpTexy\Policy pro jednotkové testy.
 * Skutečnou politiku dodává wp-texy a ověřují ji integrační testy.
 */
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
        public readonly int $version = 3,
        public readonly bool $linkNoFollow = true,
    ) {
    }

    public function applyTo(Texy $texy): void
    {
        foreach (array_keys($texy->allowedSyntax) as $name) {
            $texy->allowedSyntax[$name] = ($this->allowedSyntax[$name] ?? false) === true;
        }

        $texy->htmlPolicy->allowedTags = $this->allowedTags;
        $texy->htmlPolicy->allowedClasses = $this->allowedClasses;
        $texy->htmlPolicy->allowedStyles = $this->allowedStyles;
        $texy->urlPolicy->linkPattern = $this->linkSchemes;
        $texy->urlPolicy->imagePattern = $this->imageSchemes;
        $texy->htmlOutput->linkNoFollow = $this->linkNoFollow;
    }

    public function intersect(self $other): self
    {
        $syntax = [];

        foreach ($this->allowedSyntax as $name => $enabled) {
            if ($enabled && ($other->allowedSyntax[$name] ?? false)) {
                $syntax[$name] = true;
            }
        }

        return new self(
            $other->id,
            $syntax,
            $other->allowedTags,
            $other->allowedClasses,
            $other->allowedStyles,
            $this->linkSchemes,
            $this->imageSchemes,
            max($this->version, $other->version),
            $this->linkNoFollow || $other->linkNoFollow,
        );
    }
}
