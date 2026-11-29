<?php

declare(strict_types=1);

namespace Tests\Filesystem\Exception;

use Exception;
use Omega\Filesystem\Exception\ExceptionInterface;
use Omega\Filesystem\Exception\FileAlreadyExistsException;
use Omega\Filesystem\Exception\FileNotFoundException;
use Omega\Filesystem\Exception\UnexpectedFileExcption;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(FileAlreadyExistsException::class)]
#[CoversClass(FileNotFoundException::class)]
#[CoversClass(UnexpectedFileExcption::class)]
final class FilesystemExceptionTest extends TestCase
{
    private static function keyOf(object $exception): string
    {
        $value = (new ReflectionProperty($exception, 'key'))->getValue($exception);

        return is_string($value) ? $value : '';
    }

    public function testFileAlreadyExistsExceptionBuildsDefaultMessage(): void
    {
        $exception = new FileAlreadyExistsException('dir/file.txt');

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertInstanceOf(ExceptionInterface::class, $exception);
        $this->assertSame('dir/file.txt', self::keyOf($exception));
        $this->assertSame(0, $exception->getCode());
        $this->assertNull($exception->getPrevious());
        $this->assertSame(
            'The file dir/file.txt already exists and can not be overwritten.',
            $exception->getMessage()
        );
    }

    public function testFileAlreadyExistsExceptionKeepsCodeAndPrevious(): void
    {
        $previous = new Exception('previous');
        $exception = new FileAlreadyExistsException('file.txt', 12, $previous);

        $this->assertSame('file.txt', self::keyOf($exception));
        $this->assertSame(12, $exception->getCode());
        $this->assertSame($previous, $exception->getPrevious());
        $this->assertSame(
            'The file file.txt already exists and can not be overwritten.',
            $exception->getMessage()
        );
    }

    public function testFileNotFoundExceptionBuildsDefaultMessage(): void
    {
        $exception = new FileNotFoundException('dir/missing.txt');

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertInstanceOf(ExceptionInterface::class, $exception);
        $this->assertSame('dir/missing.txt', self::keyOf($exception));
        $this->assertSame(0, $exception->getCode());
        $this->assertNull($exception->getPrevious());
        $this->assertSame('The file "dir/missing.txt" was not found.', $exception->getMessage());
    }

    public function testFileNotFoundExceptionKeepsCodeAndPrevious(): void
    {
        $previous = new Exception('previous');
        $exception = new FileNotFoundException('missing.txt', 7, $previous);

        $this->assertSame('missing.txt', self::keyOf($exception));
        $this->assertSame(7, $exception->getCode());
        $this->assertSame($previous, $exception->getPrevious());
        $this->assertSame('The file "missing.txt" was not found.', $exception->getMessage());
    }

    public function testUnexpectedFileExceptionBuildsDefaultMessage(): void
    {
        $exception = new UnexpectedFileExcption('dir/unexpected.txt');

        $this->assertInstanceOf(RuntimeException::class, $exception);
        $this->assertInstanceOf(ExceptionInterface::class, $exception);
        $this->assertSame('dir/unexpected.txt', self::keyOf($exception));
        $this->assertSame(0, $exception->getCode());
        $this->assertNull($exception->getPrevious());
        $this->assertSame(
            'The file "dir/unexpected.txt" was not supposed to exist.',
            $exception->getMessage()
        );
    }

    public function testUnexpectedFileExceptionKeepsCodeAndPrevious(): void
    {
        $previous = new Exception('previous');
        $exception = new UnexpectedFileExcption('unexpected.txt', 21, $previous);

        $this->assertSame('unexpected.txt', self::keyOf($exception));
        $this->assertSame(21, $exception->getCode());
        $this->assertSame($previous, $exception->getPrevious());
        $this->assertSame(
            'The file "unexpected.txt" was not supposed to exist.',
            $exception->getMessage()
        );
    }
}
