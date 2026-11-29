<?php

declare(strict_types=1);

namespace Tests\Filesystem\Adapter\Amazon;

final class AsyncConfigStub
{
    public function get(string $name): string
    {
        return 'us-west-2';
    }
}
