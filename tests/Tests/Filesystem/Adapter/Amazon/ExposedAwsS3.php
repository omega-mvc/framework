<?php

declare(strict_types=1);

namespace Tests\Filesystem\Adapter\Amazon;

use Omega\Filesystem\Adapter\Amazon\AwsS3;

final class ExposedAwsS3 extends AwsS3
{
    public function serviceForTest(): object
    {
        return $this->service;
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    public function optionsFor(string $key, array $options = []): array
    {
        return $this->getOptions($key, $options);
    }

    public function pathFor(string $key): string
    {
        return $this->computePath($key);
    }

    public function keyFor(string $path): string
    {
        return $this->computeKey($path);
    }

    public function mimeFor(string $content): string
    {
        return $this->guessContentType($content);
    }

    public function ensure(): bool
    {
        return $this->ensureBucketExists();
    }
}
