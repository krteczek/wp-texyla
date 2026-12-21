<?php

declare(strict_types=1);

namespace Texyla\Http;

interface RequestContext
{
    public function getMethod(): string;
    public function getContentType(): string;
}
