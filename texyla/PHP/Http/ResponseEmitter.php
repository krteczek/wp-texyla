<?php

declare(strict_types=1);

namespace Texyla\Http;

interface ResponseEmitter
{
    /**
     * @param array<string, string> $headers
     */
    public function emit(int $statusCode, array $headers, string $body): void;
}
