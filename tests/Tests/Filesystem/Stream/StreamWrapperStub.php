<?php

declare(strict_types=1);

namespace Tests\Filesystem\Stream;

use Omega\Filesystem\Stream\StreamInterface;
use Omega\Filesystem\Stream\StreamWrapper;

final class StreamWrapperStub extends StreamWrapper
{
    public StreamInterface $streamToReturn;

    protected function createStream(string $path): StreamInterface
    {
        return $this->streamToReturn;
    }
}
