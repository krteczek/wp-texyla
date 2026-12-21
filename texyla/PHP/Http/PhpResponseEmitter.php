<?php

declare(strict_types=1);

namespace Texyla\Http;

final class PhpResponseEmitter implements ResponseEmitter
{
    /**
     * @param array<string, string> $headers
     */
    public function emit(int $statusCode, array $headers, string $body): void
    {
        http_response_code($statusCode);

        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }

        echo $body;
    }
}
