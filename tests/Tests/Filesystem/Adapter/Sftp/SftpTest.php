<?php

declare(strict_types=1);

namespace Tests\Filesystem\Adapter\Sftp;

use LogicException;
use Omega\Filesystem\Adapter\Sftp\Sftp;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(Sftp::class)]
final class SftpTest extends TestCase
{
    public function testConstructsWithDefaultsAndThrowsWhenLibraryIsMissing(): void
    {
        $adapter = new Sftp(new FakeSftp());

        $reflection = new \ReflectionClass(Sftp::class);
        $this->assertFalse($reflection->getProperty('initialized')->getValue($adapter));
        $this->assertNull($reflection->getProperty('directory')->getValue($adapter));
        $this->assertFalse($reflection->getProperty('create')->getValue($adapter));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('phpseclib/phpseclib');

        new class (new FakeSftp()) extends Sftp {
            protected function hasSftpSupport(): bool
            {
                return false;
            }
        };
    }

    public function testReadsContentAndReturnsFalseWhenUnavailable(): void
    {
        $sftp          = new FakeSftp();
        $sftp->getValue = 'hello';
        $adapter       = new Sftp($sftp);

        $this->assertSame('hello', $adapter->read('file.txt'));

        $sftp->getValue = false;
        $this->assertFalse($adapter->read('file.txt'));
    }

    public function testRenamesAFile(): void
    {
        $sftp = new FakeSftp();
        $adapter = new Sftp($sftp, '/root');

        $this->assertTrue($adapter->rename('a.txt', 'sub/b.txt'));
        $this->assertContains(['rename', '/root/a.txt', '/root/sub/b.txt'], $sftp->calls);
    }

    public function testWritesAFileAndReturnsItsSize(): void
    {
        $sftp           = new FakeSftp();
        $sftp->statValue = ['size' => 5];
        $adapter        = new Sftp($sftp, '/root');

        $this->assertSame(5, $adapter->write('file.txt', 'hello'));
        $this->assertContains(['put', '/root/file.txt', 'hello'], $sftp->calls);
    }

    public function testWriteReturnsFalseWhenUploadFails(): void
    {
        $sftp            = new FakeSftp();
        $sftp->putResult = false;
        $adapter         = new Sftp($sftp);

        $this->assertFalse($adapter->write('file.txt', 'content'));
    }

    public function testWriteReturnsFalseWhenStatIsNotArray(): void
    {
        $sftp            = new FakeSftp();
        $sftp->statValue = false;
        $adapter         = new Sftp($sftp);

        $this->assertFalse($adapter->write('file.txt', 'content'));
    }

    public function testWriteReturnsFalseWhenSizeIsMissingOrNotInteger(): void
    {
        $sftp            = new FakeSftp();
        $sftp->statValue = [];
        $adapter         = new Sftp($sftp);

        $this->assertFalse($adapter->write('file.txt', 'content'));

        $sftp->statValue = ['size' => '5'];
        $this->assertFalse($adapter->write('file.txt', 'content'));
    }

    public function testExistsUsesStatResult(): void
    {
        $sftp            = new FakeSftp();
        $sftp->statValue = ['size' => 1];
        $adapter         = new Sftp($sftp);

        $this->assertTrue($adapter->exists('file.txt'));

        $sftp->statValue = false;
        $this->assertFalse($adapter->exists('file.txt'));
    }

    public function testIsDirectoryHandlesEveryBranch(): void
    {
        $sftp = new FakeSftp();
        $adapter = new Sftp($sftp, '/root');

        $this->assertTrue($adapter->isDirectory('sub'));
        $this->assertContains(['chdir', '/root/sub'], $sftp->calls);

        $sftp->chdirResult = false;
        $this->assertFalse($adapter->isDirectory('sub'));

        $sftp->pwdValue    = false;
        $sftp->chdirResult = true;
        $this->assertFalse($adapter->isDirectory('sub'));
    }

    public function testKeysReturnsEmptyWhenDirectoryOrListingIsUnavailable(): void
    {
        $sftp                = new FakeSftp();
        $sftp->fileExistsResult = false;
        $adapter             = new Sftp($sftp);

        $this->assertSame([], $adapter->keys());

        $sftp->fileExistsResult = true;
        $sftp->rawlistValue     = false;
        $this->assertIsArray($adapter->keys());
        $this->assertSame([], $adapter->keys());
    }

    public function testKeysCollectsFilesDirectoriesAndNestedItems(): void
    {
        $sftp = $this->makeListingSftp();
        $adapter = new Sftp($sftp);

        $this->assertSame([
            'plain.txt',
            'notype',
            'subdir',
            'subdir/nested.txt',
            'subdir/inner',
            'subdir/inner/deep.txt',
        ], $adapter->keys());
    }

    public function testListKeysReturnsRawKeysWhenDirectoryMatchesPrefix(): void
    {
        $adapter = new Sftp($this->makeListingSftp());

        $this->assertSame([
            'keys' => ['plain.txt', 'notype', 'subdir/nested.txt', 'subdir/inner/deep.txt'],
            'dirs' => ['subdir', 'subdir/inner'],
        ], $adapter->listKeys(''));
    }

    public function testListKeysFiltersKeysAndDirectoriesByPrefix(): void
    {
        $adapter = new Sftp($this->makeListingSftp());

        $this->assertSame([
            'keys' => ['plain.txt'],
            'dirs' => [],
        ], $adapter->listKeys('plain'));

        $this->assertSame([
            'keys' => ['subdir/nested.txt', 'subdir/inner/deep.txt'],
            'dirs' => ['subdir/inner'],
        ], $adapter->listKeys('subdir/'));
    }

    public function testListKeysReturnsEmptyWhenPrefixCannotBeMatched(): void
    {
        $adapter = new class (new FakeSftp()) extends Sftp {
            /** @return array<int, string>|null */
            protected function matchPrefix(string $prefix): ?array
            {
                return null;
            }
        };

        $this->assertSame(['keys' => [], 'dirs' => []], $adapter->listKeys('anything'));
    }

    public function testMtimeHandlesEveryBranch(): void
    {
        $sftp            = new FakeSftp();
        $sftp->statValue = ['mtime' => 123];
        $adapter         = new Sftp($sftp);

        $this->assertSame(123, $adapter->mtime('file.txt'));

        $sftp->statValue = false;
        $this->assertFalse($adapter->mtime('file.txt'));

        $sftp->statValue = [];
        $this->assertFalse($adapter->mtime('file.txt'));

        $sftp->statValue = ['mtime' => '123'];
        $this->assertFalse($adapter->mtime('file.txt'));
    }

    public function testDeletesAFile(): void
    {
        $sftp = new FakeSftp();
        $adapter = new Sftp($sftp, '/root');

        $this->assertTrue($adapter->delete('file.txt'));
        $this->assertContains(['delete', '/root/file.txt', false], $sftp->calls);

        $sftp->deleteResult = false;
        $this->assertFalse($adapter->delete('file.txt'));
    }

    public function testCreateFileSetsSizeOnlyWhenStatIsValid(): void
    {
        $filesystem = $this->createStub(\Omega\Filesystem\Filesystem::class);
        $sftp       = new FakeSftp();
        $adapter    = new Sftp($sftp, '/root');

        $sftp->statValue = ['size' => 42];
        $this->assertSame(42, $adapter->createFile('file.txt', $filesystem)->getSize());

        $sftp->statValue = false;
        $this->assertSame($this->zeroSize(), $adapter->createFile('file.txt', $filesystem)->getSize());

        $sftp->statValue = ['size' => $this->nonIntegerSize()];
        // @phpstan-ignore-next-line
        $this->assertSame($this->zeroSize(), $adapter->createFile('file.txt', $filesystem)->getSize());
    }

    private function nonIntegerSize(): string
    {
        return '42';
    }

    private function zeroSize(): mixed
    {
        return 0;
    }

    public function testInitializeOnlyRunsOnceAndUsesDirectoryConfiguration(): void
    {
        $sftp              = new FakeSftp();
        $sftp->chdirResult = false;
        $adapter           = new Sftp($sftp, '/root', true);

        $adapter->exists('one.txt');
        $adapter->exists('two.txt');

        $this->assertSame(1, count(array_filter(
            $sftp->calls,
            static fn (array $call): bool => 'mkdir' === $call[0]
        )));
    }

    public function testEnsureDirectoryExistsHandlesEveryBranch(): void
    {
        $sftp = new FakeSftp();
        $sftp->pwdValue = false;
        $adapter = new Sftp($sftp, '/root', true);

        try {
            $adapter->exists('file.txt');
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Unable to determine the current SFTP directory.', $exception->getMessage());
        }

        $sftp           = new FakeSftp();
        $adapter        = new Sftp($sftp, '/root');
        $adapter->exists('file.txt');
        $this->assertNotContains('mkdir', array_column($sftp->calls, 0));

        $sftp              = new FakeSftp();
        $sftp->chdirResult = false;
        $adapter           = new Sftp($sftp, '/root', true);
        $adapter->exists('file.txt');
        $this->assertContains('mkdir', array_column($sftp->calls, 0));

        $sftp             = new FakeSftp();
        $sftp->chdirResult = false;
        $sftp->mkdirResult = false;
        $adapter          = new Sftp($sftp, '/root', true);

        try {
            $adapter->exists('file.txt');
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('could not be created (denied)', $exception->getMessage());
        }

        $sftp             = new FakeSftp();
        $sftp->chdirResult = false;
        $adapter          = new Sftp($sftp, '/root');

        try {
            $adapter->exists('file.txt');
            $this->fail('Expected RuntimeException.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('does not exist', $exception->getMessage());
        }
    }

    private function makeListingSftp(): FakeSftp
    {
        $sftp = new FakeSftp();
        $sftp->listings = [
            '/' => [
                '.'       => ['type' => 2],
                '..'      => ['type' => 2],
                'bad'     => false,
                'plain.txt' => ['type' => 1],
                'notype'  => ['size' => 1],
                'subdir'  => ['type' => 2],
            ],
            '/subdir' => [
                'nested.txt' => ['type' => 1],
                'inner'      => ['type' => 2],
            ],
            '/subdir/inner' => [
                'deep.txt' => ['type' => 1],
            ],
        ];

        return $sftp;
    }
}
