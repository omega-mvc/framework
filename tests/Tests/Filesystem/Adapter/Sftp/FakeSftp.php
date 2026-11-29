<?php

declare(strict_types=1);

namespace Tests\Filesystem\Adapter\Sftp;

use phpseclib3\Net\SFTP as SecLibSFTP;

/**
 * @phpstan-type Listing array<string, array<string, mixed>>
 */
final class FakeSftp extends SecLibSFTP
{
    public string|bool $pwdValue = '/';
    public bool $chdirResult = true;
    /** @var array<string, mixed>|false */
    public array|false $rawlistValue = [];
    /** @var array<string, array<string, mixed>> */
    public array $listings = [];
    /** @var array<string, mixed>|false */
    public array|false $statValue = [];
    public bool $mkdirResult = true;
    public bool $putResult = true;
    public string|bool $getValue = false;
    public bool $deleteResult = true;
    public bool $fileExistsResult = true;
    public bool $renameResult = true;
    public string $lastError = 'denied';
    /** @var list<array<int, mixed>> */
    public array $calls = [];

    public function __construct()
    {
    }

    public function __destruct()
    {
    }

    public function pwd(): string|bool
    {
        return $this->pwdValue;
    }

    /** @param string $dir */
    public function chdir($dir): bool
    {
        $this->calls[] = ['chdir', $dir];

        return $this->chdirResult;
    }

    /**
     * @param string $dir
     * @param bool   $recursive
     * @return array<string, mixed>|false
     */
    public function rawlist($dir = '.', $recursive = false): array|false
    {
        $this->calls[] = ['rawlist', $dir];

        return $this->listings[$dir] ?? $this->rawlistValue;
    }

    /**
     * @param string $filename
     * @return array<string, mixed>|false
     */
    public function stat($filename): array|false
    {
        $this->calls[] = ['stat', $filename];

        return $this->statValue;
    }

    /**
     * @param string $dir
     * @param int    $mode
     * @param bool   $recursive
     */
    public function mkdir($dir, $mode = -1, $recursive = false): bool
    {
        $this->calls[] = ['mkdir', $dir, $mode, $recursive];

        return $this->mkdirResult;
    }

    /**
     * @param string                 $remote_file
     * @param string|resource        $data
     * @param int                    $mode
     * @param int                    $start
     * @param int                    $local_start
     * @param callable|null          $progressCallback
     */
    public function put(
        $remote_file,
        $data,
        $mode = self::SOURCE_STRING,
        $start = -1,
        $local_start = -1,
        $progressCallback = null
    ): bool {
        $this->calls[] = ['put', $remote_file, $data];

        return $this->putResult;
    }

    /**
     * @param string                       $remote_file
     * @param string|bool|resource|callable $local_file
     * @param int                          $offset
     * @param int                          $length
     * @param callable|null                $progressCallback
     */
    public function get(
        $remote_file,
        $local_file = false,
        $offset = 0,
        $length = -1,
        $progressCallback = null
    ): string|bool {
        return $this->getValue;
    }

    /**
     * @param string $path
     * @param bool   $recursive
     */
    public function delete($path, $recursive = true): bool
    {
        $this->calls[] = ['delete', $path, $recursive];

        return $this->deleteResult;
    }

    /** @param string $path */
    public function file_exists($path): bool
    {
        $this->calls[] = ['file_exists', $path];

        return $this->fileExistsResult;
    }

    /**
     * @param string $oldname
     * @param string $newname
     */
    public function rename($oldname, $newname): bool
    {
        $this->calls[] = ['rename', $oldname, $newname];

        return $this->renameResult;
    }

    public function getLastSFTPError(): string
    {
        return $this->lastError;
    }
}
