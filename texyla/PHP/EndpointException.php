<?php

declare(strict_types=1);

namespace Texyla;

final class EndpointException extends \RuntimeException
{
    /**
     * @param array<string, int|string> $params Variable parts of the message for
     *     client-side translation; the `reason` item distinguishes variants
     *     of the same code
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        private readonly ?string $internalMessage = null,
        public readonly array $params = [],
    ) {
        parent::__construct($message);
    }

    public function hasInternalMessage(): bool
    {
        return $this->internalMessage !== null;
    }

    public function getInternalMessage(): ?string
    {
        return $this->internalMessage;
    }
}
