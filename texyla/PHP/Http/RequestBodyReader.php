<?php

declare(strict_types=1);

namespace Texyla\Http;

interface RequestBodyReader
{
    public function read(int $maxBytes): string;
}
