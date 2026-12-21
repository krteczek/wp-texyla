<?php

declare(strict_types=1);

namespace Texyla;

final class EndpointRequest
{
    /**
     * @param array<string, mixed> $texyConfig
     */
    public function __construct(
        public readonly string $text,
        public readonly array $texyConfig,
    ) {
    }
}
