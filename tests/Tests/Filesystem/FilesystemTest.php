<?php

declare(strict_types=1);

namespace Tests\Filesystem;

use InvalidArgumentException;
use RuntimeException;
use Omega\Filesystem\Adapter\Memory\InMemory;
use Omega\Filesystem\Contracts\ListKeysAwareInterface;
use Omega\Filesystem\Exception\FileAlreadyExistsException;
use Omega\Filesystem\Exception\FileNotFoundException;
use Omega\Filesystem\Exception\UnexpectedFileExcption;
use Omega\Filesystem\Filesystem;
use Omega\Filesystem\Stream\InMemoryBuffer;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Filesystem::class)]
final class FilesystemTest extends TestCase
{
    private InMemory $adapter;

    private Filesystem $fs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adapter = new InMemory();
        $this->fs      = new Filesystem($this->adapter);
    }

    public function testReturnsTheAdapter(): void
    {
        $this->assertSame($this->adapter, $this->fs->getAdapter());
    }

    public function testChecksIfKeyExists(): void
    {
        $this->adapter->write('file.txt', 'content');
        $this->assertTrue($this->fs->has('file.txt'));
        $this->assertFalse($this->fs->has('missing.txt'));
    }

    public function testThrowsOnEmptyKey(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('Object path is empty.');

        $this->fs->has('');
    }

    public function testWritesANewFileAndReturnsByteCount(): void
    {
        $bytes = $this->fs->write('new.txt', 'hello');
        $this->assertSame(5, $bytes);
        $this->assertSame('hello', $this->fs->read('new.txt'));
    }

    public function testThrowsWhenWritingExistingFileWithoutOverwrite(): void
    {
        $this->fs->write('file.txt', 'content');

        $this->expectException(FileAlreadyExistsException::class);

        $this->fs->write('file.txt', 'new content');
    }

    public function testOverwritesExistingFileWhenOverwriteIsTrue(): void
    {
        $this->fs->write('file.txt', 'old');
        $this->fs->write('file.txt', 'new', true);
        $this->assertSame('new', $this->fs->read('file.txt'));
    }

    public function testReadsAnExistingFile(): void
    {
        $this->fs->write('file.txt', 'content');
        $this->assertSame('content', $this->fs->read('file.txt'));
    }

    public function testThrowsWhenReadingNonExistentFile(): void
    {
        $this->expectException(FileNotFoundException::class);

        $this->fs->read('missing.txt');
    }

    public function testDeletesAnExistingFile(): void
    {
        $this->fs->write('file.txt', 'content');
        $this->assertTrue($this->fs->delete('file.txt'));
        $this->assertFalse($this->fs->has('file.txt'));
    }

    public function testThrowsWhenDeletingNonExistentFile(): void
    {
        $this->expectException(FileNotFoundException::class);

        $this->fs->delete('missing.txt');
    }

    public function testGetsAFileObject(): void
    {
        $this->fs->write('file.txt', 'content');
        $file = $this->fs->get('file.txt');
        $this->assertSame('file.txt', $file->getKey());
    }

    public function testGetsAFileWithCreateFlag(): void
    {
        $file = $this->fs->get('new.txt', true);
        $this->assertSame('new.txt', $file->getKey());
    }

    public function testThrowsWhenGettingNonExistentFileWithoutCreate(): void
    {
        $this->expectException(FileNotFoundException::class);

        $this->fs->get('missing.txt');
    }

    public function testGetsAFileFromRegister(): void
    {
        $file1 = $this->fs->get('file.txt', true);
        $file2 = $this->fs->get('file.txt', true);
        $this->assertSame($file1, $file2);
    }

    public function testReturnsKeys(): void
    {
        $this->fs->write('a.txt', 'a');
        $this->fs->write('b.txt', 'b');
        $keys = $this->fs->keys();
        $this->assertCount(2, $keys);
    }

    public function testListsKeysWithPrefix(): void
    {
        $this->fs->write('dir/file.txt', 'content');
        $this->fs->write('other.txt', 'other');
        $result = $this->fs->listKeys('dir/');
        $this->assertContains('dir/file.txt', $result['keys']);
    }

    public function testReturnsModificationTime(): void
    {
        $this->fs->write('file.txt', 'content');
        $mtime = $this->fs->mtime('file.txt');
        $this->assertGreaterThanOrEqual(0, $mtime);
    }

    public function testThrowsWhenGettingMtimeOfNonExistentFile(): void
    {
        $this->expectException(FileNotFoundException::class);

        $this->fs->mtime('missing.txt');
    }

    public function testComputesChecksum(): void
    {
        $this->fs->write('file.txt', 'hello');
        $checksum = $this->fs->checksum('file.txt');
        $this->assertSame(md5('hello'), $checksum);
    }

    public function testComputesSize(): void
    {
        $this->fs->write('file.txt', 'hello');
        $this->assertSame(5, $this->fs->size('file.txt'));
    }

    public function testCreatesAStreamForNonStreamAdapter(): void
    {
        $this->fs->write('file.txt', 'content');
        $stream = $this->fs->createStream('file.txt');
        $this->assertInstanceOf(InMemoryBuffer::class, $stream);
    }

    public function testCreatesAFileObject(): void
    {
        $file = $this->fs->createFile('file.txt');
        $this->assertSame('file.txt', $file->getKey());
    }

    public function testReturnsMimeTypeForFileWithMimeProvider(): void
    {
        $this->fs->write('file.txt', 'hello');
        $mimeType = $this->fs->mimeType('file.txt');
        $this->assertNotEmpty($mimeType);
    }

    public function testThrowsWhenGettingMimeTypeOfNonExistentFile(): void
    {
        $this->expectException(FileNotFoundException::class);

        $this->fs->mimeType('missing.txt');
    }

    public function testChecksIfKeyIsADirectory(): void
    {
        $this->assertFalse($this->fs->isDirectory('anything'));
    }

    public function testClearsFileRegister(): void
    {
        $file1 = $this->fs->get('file.txt', true);
        $this->fs->clearFileRegister();
        $file2 = $this->fs->createFile('file.txt');
        $this->assertNotSame($file1, $file2);
    }

    public function testRemovesFromRegister(): void
    {
        $file1 = $this->fs->get('file.txt', true);
        $this->fs->removeFromRegister('file.txt');
        $file2 = $this->fs->createFile('file.txt');
        $this->assertNotSame($file1, $file2);
    }

    public function testRenameMovesAFile(): void
    {
        $this->fs->write('old.txt', 'content');
        $this->assertTrue($this->fs->rename('old.txt', 'new.txt'));
        $this->assertTrue($this->fs->has('new.txt'));
        $this->assertFalse($this->fs->has('old.txt'));
    }

    public function testRenameThrowsWhenTargetExists(): void
    {
        $this->fs->write('old.txt', 'content');
        $this->fs->write('new.txt', 'other');

        $this->expectException(UnexpectedFileExcption::class);

        $this->fs->rename('old.txt', 'new.txt');
    }

    public function testRenameThrowsWhenSourceNotFound(): void
    {
        $this->expectException(FileNotFoundException::class);

        $this->fs->rename('missing.txt', 'new.txt');
    }

    public function testRenameThrowsWhenAdapterFails(): void
    {
        $adapter = new class extends InMemory {
            public function rename(string $sourceKey, string $targetKey): bool
            {
                return false;
            }
        };
        $adapter->write('old.txt', 'content');
        $fs = new Filesystem($adapter);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Could not rename the "old.txt" key to "new.txt".');

        $fs->rename('old.txt', 'new.txt');
    }

    public function testRenameMovesTheRegisteredFile(): void
    {
        $this->fs->write('old.txt', 'content');
        $file = $this->fs->get('old.txt', true);

        $this->assertTrue($this->fs->rename('old.txt', 'new.txt'));
        $this->assertSame($file, $this->fs->createFile('new.txt'));
        $this->assertNotSame($file, $this->fs->createFile('old.txt'));
    }

    public function testListsKeysWithEmptyAdapter(): void
    {
        $this->assertSame(['keys' => [], 'dirs' => []], $this->fs->listKeys());
    }

    public function testListsKeysWithEmptyPrefix(): void
    {
        $this->fs->write('a.txt', 'a');
        $this->fs->write('b.txt', 'b');

        $this->assertSame(['a.txt', 'b.txt'], $this->fs->listKeys()['keys']);
    }

    public function testListsKeysIgnoresNonMatchingPrefix(): void
    {
        $this->fs->write('dir/file.txt', 'content');
        $this->fs->write('other.txt', 'other');

        $this->assertSame(
            ['keys' => [], 'dirs' => []],
            $this->fs->listKeys('missing/')
        );
    }

    public function testListsKeysSeparatesDirectoriesFromFiles(): void
    {
        $adapter = new class extends InMemory {
            public function isDirectory(string $key): bool
            {
                return true;
            }
        };
        $adapter->write('dir/one', 'one');
        $adapter->write('dir/two', 'two');
        $fs = new Filesystem($adapter);

        $this->assertSame(['dir/one', 'dir/two'], $fs->listKeys('dir/')['dirs']);
        $this->assertSame(['dir/one', 'dir/two'], $fs->listKeys()['dirs']);
    }

    public function testListsKeysSeparatesMixedEntriesWithEmptyPrefix(): void
    {
        $adapter = new class extends InMemory {
            public function isDirectory(string $key): bool
            {
                return str_starts_with($key, 'dir/');
            }
        };
        $adapter->write('a.txt', 'a');
        $adapter->write('dir/one', 'one');
        $adapter->write('b.txt', 'b');
        $adapter->write('dir/two', 'two');
        $fs = new Filesystem($adapter);

        $this->assertSame(['a.txt', 'b.txt'], $fs->listKeys()['keys']);
        $this->assertSame(['dir/one', 'dir/two'], $fs->listKeys()['dirs']);
    }

    public function testListsKeysFiltersAndSeparatesMixedEntries(): void
    {
        $adapter = new class extends InMemory {
            public function isDirectory(string $key): bool
            {
                return $key === 'dir/one';
            }
        };
        $adapter->write('dir/one', 'one');
        $adapter->write('dir/file.txt', 'file');
        $adapter->write('other.txt', 'other');
        $fs = new Filesystem($adapter);

        $result = $fs->listKeys('dir/');
        $this->assertSame(['dir/file.txt'], $result['keys']);
        $this->assertSame(['dir/one'], $result['dirs']);
    }

    public function testListsKeysWithEmptyAdapterAndNonEmptyPrefix(): void
    {
        $this->assertSame(
            ['keys' => [], 'dirs' => []],
            $this->fs->listKeys('missing/')
        );
    }

    public function testListsKeysIgnoresNonMatchingDirectories(): void
    {
        $adapter = new class extends InMemory {
            public function isDirectory(string $key): bool
            {
                return true;
            }
        };
        $adapter->write('dir/one', 'one');
        $adapter->write('other.txt', 'other');
        $fs = new Filesystem($adapter);

        $this->assertSame(['keys' => [], 'dirs' => []], $fs->listKeys('missing/'));
    }

    public function testListsKeysWithSingleFileAndEmptyPrefix(): void
    {
        $this->fs->write('a.txt', 'a');

        $this->assertSame(['a.txt'], $this->fs->listKeys()['keys']);
    }

    public function testListsKeysWithSingleDirectoryAndMatchingPrefix(): void
    {
        $adapter = new class extends InMemory {
            public function isDirectory(string $key): bool
            {
                return true;
            }
        };
        $adapter->write('dir/one', 'one');
        $fs = new Filesystem($adapter);

        $this->assertSame(['dir/one'], $fs->listKeys('dir/')['dirs']);
    }

    public function testListsKeysWithSingleFileAndMatchingPrefix(): void
    {
        $adapter = new class extends InMemory {
            public function isDirectory(string $key): bool
            {
                return false;
            }
        };
        $adapter->write('dir/one.txt', 'one');
        $fs = new Filesystem($adapter);

        $this->assertSame(['dir/one.txt'], $fs->listKeys('dir/')['keys']);
    }

    public function testListsKeysWithSingleNonMatchingFile(): void
    {
        $this->fs->write('other.txt', 'other');

        $this->assertSame(
            ['keys' => [], 'dirs' => []],
            $this->fs->listKeys('missing/')
        );
    }

    public function testListsKeysWithSingleNonMatchingDirectory(): void
    {
        $adapter = new class extends InMemory {
            public function isDirectory(string $key): bool
            {
                return true;
            }
        };
        $adapter->write('other', 'other');
        $fs = new Filesystem($adapter);

        $this->assertSame(
            ['keys' => [], 'dirs' => []],
            $fs->listKeys('missing/')
        );
    }

    public function testListsKeysPropagatesExceptionFromAdapterKeys(): void
    {
        $adapter = new class extends InMemory {
            public function keys(): array
            {
                throw new RuntimeException('keys failed');
            }
        };
        $fs = new Filesystem($adapter);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('keys failed');
        $fs->listKeys();
    }

    public function testListsKeysDelegatesToAwareAdapter(): void
    {
        $adapter = new class extends InMemory implements ListKeysAwareInterface {
            public function listKeys(string $prefix = ''): array
            {
                return ['keys' => ['a.txt'], 'dirs' => ['dir']];
            }
        };
        $fs = new Filesystem($adapter);

        $this->assertSame(
            ['keys' => ['a.txt'], 'dirs' => ['dir']],
            $fs->listKeys('a')
        );
    }

    public function testWriteThrowsWhenAdapterFails(): void
    {
        $adapter = new class extends InMemory {
            public function write(string $key, string $content, ?array $metadata = null): int|false
            {
                return false;
            }
        };
        $fs = new Filesystem($adapter);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Could not write the "file.txt" key content.');

        $fs->write('file.txt', 'content');
    }

    public function testReadThrowsWhenAdapterFails(): void
    {
        $adapter = new class extends InMemory {
            public function read(string $key): string|false
            {
                return false;
            }
        };
        $adapter->write('file.txt', 'content');
        $fs = new Filesystem($adapter);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Could not read the "file.txt" key content.');

        $fs->read('file.txt');
    }

    public function testDeleteThrowsWhenAdapterFails(): void
    {
        $adapter = new class extends InMemory {
            public function delete(string $key): bool
            {
                return false;
            }
        };
        $adapter->write('file.txt', 'content');
        $fs = new Filesystem($adapter);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Could not remove the "file.txt" key.');

        $fs->delete('file.txt');
    }

    public function testMtimeThrowsWhenAdapterFails(): void
    {
        $adapter = new class extends InMemory {
            public function mtime(string $key): int|false
            {
                return false;
            }
        };
        $adapter->write('file.txt', 'content');
        $fs = new Filesystem($adapter);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Could not retrieve the last modified time of the "file.txt" key.');

        $fs->mtime('file.txt');
    }

    public function testChecksumUsesChecksumCalculatorAdapter(): void
    {
        $adapter = new class extends InMemory implements \Omega\Filesystem\Contracts\ChecksumCalculatorInterface {
            public function checksum(string $key): string
            {
                return 'adapter-checksum';
            }
        };
        $adapter->write('file.txt', 'content');
        $fs = new Filesystem($adapter);

        $this->assertSame('adapter-checksum', $fs->checksum('file.txt'));
    }

    public function testSizeUsesSizeCalculatorAdapter(): void
    {
        $adapter = new class extends InMemory implements \Omega\Filesystem\Contracts\SizeCalculatorInterface {
            public function size(string $key): int
            {
                return 7;
            }
        };
        $adapter->write('file.txt', 'seven!!');
        $fs = new Filesystem($adapter);

        $this->assertSame(7, $fs->size('file.txt'));
    }

    public function testSizeThrowsWhenSizeCalculatorAdapterFails(): void
    {
        $adapter = new class extends InMemory implements \Omega\Filesystem\Contracts\SizeCalculatorInterface {
            public function size(string $key): int|false
            {
                return false;
            }
        };
        $adapter->write('file.txt', 'content');
        $fs = new Filesystem($adapter);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('Could not determine the size of the "file.txt" key.');

        $fs->size('file.txt');
    }

    public function testCreateStreamUsesStreamFactoryAdapter(): void
    {
        $stream = $this->createStub(\Omega\Filesystem\Stream\StreamInterface::class);
        $adapter = new class ($stream) extends InMemory implements \Omega\Filesystem\Contracts\StreamFactoryInterface {
            public function __construct(private \Omega\Filesystem\Stream\StreamInterface $stream)
            {
                parent::__construct();
            }

            public function createStream(string $key): \Omega\Filesystem\Stream\StreamInterface
            {
                return $this->stream;
            }
        };
        $fs = new Filesystem($adapter);

        $this->assertSame($stream, $fs->createStream('file.txt'));
    }

    public function testCreateFileUsesFileFactoryAdapter(): void
    {
        $adapter = new class extends InMemory implements \Omega\Filesystem\Contracts\FileFactoryInterface {
            public function createFile(string $key, \Omega\Filesystem\Filesystem $filesystem): \Omega\Filesystem\File
            {
                return new \Omega\Filesystem\File($key, $filesystem);
            }
        };
        $fs = new Filesystem($adapter);

        $this->assertInstanceOf(\Omega\Filesystem\File::class, $fs->createFile('file.txt'));
    }

    public function testMimeTypeThrowsWhenMimeProviderAdapterFails(): void
    {
        $inner = $this->adapter;
        $inner->write('file.txt', 'content');
        $adapter = new class ($inner) implements
            \Omega\Filesystem\Adapter\FilesystemAdapterInterface,
            \Omega\Filesystem\Contracts\MimeTypeProviderInterface
        {
            public function __construct(private \Omega\Filesystem\Adapter\FilesystemAdapterInterface $inner)
            {
            }

            public function read(string $key): string|false
            {
                return $this->inner->read($key);
            }

            public function write(string $key, string $content): int|false
            {
                return $this->inner->write($key, $content);
            }

            public function exists(string $key): bool
            {
                return $this->inner->exists($key);
            }

            public function keys(): array
            {
                return $this->inner->keys();
            }

            public function mtime(string $key): int|false
            {
                return $this->inner->mtime($key);
            }

            public function delete(string $key): bool
            {
                return $this->inner->delete($key);
            }

            public function rename(string $sourceKey, string $targetKey): bool
            {
                return $this->inner->rename($sourceKey, $targetKey);
            }

            public function isDirectory(string $key): bool
            {
                return $this->inner->isDirectory($key);
            }

            public function mimeType(string $key): string|false
            {
                return false;
            }
        };
        $fs = new Filesystem($adapter);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('could not determine the MIME type of the "file.txt" key.');

        $fs->mimeType('file.txt');
    }

    public function testMimeTypeThrowsWhenAdapterCannotProvideMimeType(): void
    {
        $adapter = $this->createStub(\Omega\Filesystem\Adapter\FilesystemAdapterInterface::class);
        $adapter->method('exists')->willReturn(true);
        $fs = new Filesystem($adapter);

        $this->expectException(\LogicException::class);
        $this->expectExceptionMessageIsOrContains('cannot provide MIME type');

        $fs->mimeType('file.txt');
    }
}
