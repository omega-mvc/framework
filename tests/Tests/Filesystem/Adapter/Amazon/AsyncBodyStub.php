<?php

declare(strict_types=1);

namespace Tests\Filesystem\Adapter\Amazon;

final class AsyncBodyStub
{
    public function __construct(private string $content = '')
    {
    }

    public function getContentAsString(): string
    {
        return $this->content;
    }
}
