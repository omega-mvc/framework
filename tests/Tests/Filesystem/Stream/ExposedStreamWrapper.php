<?php

declare(strict_types=1);

namespace Tests\Filesystem\Stream;

use Omega\Filesystem\Stream\StreamInterface;
use Omega\Filesystem\Stream\StreamMode;
use Omega\Filesystem\Stream\StreamWrapper;

final class ExposedStreamWrapper extends StreamWrapper
{
    public function exposeCreateStream(string $path): StreamInterface
    {
        return parent::createStream($path);
    }

    public function exposeCreateStreamMode(string $mode): StreamMode
    {
        return parent::createStreamMode($mode);
    }

    public static function exposeStreamWrapperUnregister(string $scheme): bool
    {
        return parent::streamWrapperUnregister($scheme);
    }

    public static function exposeStreamWrapperRegister(string $scheme, string $className): bool
    {
        return parent::streamWrapperRegister($scheme, $className);
    }
}
