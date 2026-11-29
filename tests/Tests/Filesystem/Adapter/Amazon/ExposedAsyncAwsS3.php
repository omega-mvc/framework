<?php

declare(strict_types=1);

namespace Tests\Filesystem\Adapter\Amazon;

use Omega\Filesystem\Adapter\Amazon\AsyncAwsS3;

final class ExposedAsyncAwsS3 extends AsyncAwsS3
{
    public function serviceForTest(): object
    {
        return $this->service;
    }

    public function ensure(): bool
    {
        return $this->ensureBucketExists();
    }
}
