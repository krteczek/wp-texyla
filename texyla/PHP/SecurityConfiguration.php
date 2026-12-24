<?php

declare(strict_types=1);

namespace Texyla;

final class SecurityConfiguration
{
    private function __construct(
        private readonly int $maxRequestSize,
        private readonly bool $logErrors,
    ) {
    }

    public static function fromConstants(): self
    {
        $maxRequestSize = self::constantValue('TEXYLA_MAX_REQUEST_SIZE');

        if (
            !is_int($maxRequestSize)
            || $maxRequestSize < 1
            || $maxRequestSize >= PHP_INT_MAX
        ) {
            throw new \RuntimeException(
                'Invalid TEXYLA_MAX_REQUEST_SIZE configuration.',
            );
        }

        // TEXYLA_MAX_INPUT_LENGTH has not been used since contract V2; an older
        // generated endpoint may still define it, and it is ignored.

        $logErrors = self::constantValue('TEXYLA_LOG_ERRORS');

        if (!is_bool($logErrors)) {
            throw new \RuntimeException(
                'Invalid TEXYLA_LOG_ERRORS configuration.',
            );
        }

        return new self(
            $maxRequestSize,
            $logErrors,
        );
    }

    /**
     * Reads a single constant directly (without get_defined_constants(),
     * which copies all PHP and extension constants on every call).
     */
    private static function constantValue(string $name): mixed
    {
        if (!defined($name)) {
            throw new \RuntimeException(
                sprintf('Missing %s configuration.', $name),
            );
        }

        return constant($name);
    }

    public function getMaxRequestSize(): int
    {
        return $this->maxRequestSize;
    }

    public function shouldLogErrors(): bool
    {
        return $this->logErrors;
    }
}
