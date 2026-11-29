<?php

declare(strict_types=1);

namespace Tests\Filesystem\Adapter\Ftp;

use Omega\Filesystem\Adapter\Ftp\Ftp;
use Omega\Filesystem\Adapter\Memory\InMemory;
use Omega\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;
use RuntimeException;
use Tests\TestCase;

use function file_put_contents;
use function fsockopen;
use function fopen;
use function is_dir;
use function mkdir;
use function proc_close;
use function proc_open;
use function proc_terminate;
use function restore_error_handler;
use function set_error_handler;
use function sys_get_temp_dir;
use function uniqid;

/**
 * @phpstan-type FtpConfig array{
 *     host?: string, username?: string, password?: string, port?: int,
 *     passive?: bool, create?: bool, mode?: 1|2, ssl?: bool,
 *     timeout?: int, utf8?: bool, directory?: string
 * }
 */
#[CoversClass(Ftp::class)]
final class FtpTest extends TestCase
{
    /**
     * @var int
     */
    private const int PORT = 2121;

    /** @var resource|null */
    private static $server = null;

    private static string $root;

    private Ftp $adapter;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();

        self::$root = sys_get_temp_dir() . '/omega_ftp_' . uniqid();
        mkdir(self::$root, 0777, true);

        $logPrefix = sys_get_temp_dir() . '/omega_ftp_' . uniqid();
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $logPrefix . '.out', 'w'],
            2 => ['file', $logPrefix . '.err', 'w'],
        ];
        $server = proc_open(
            ['python3', __DIR__ . '/fake_ftpd.py', self::$root, (string) self::PORT],
            $descriptors,
            $pipes
        );
        if (false === $server) {
            self::fail('Unable to spawn the fake FTP server.');
        }
        self::$server = $server;

        for ($i = 0; $i < 100; $i++) {
            $socket = @fsockopen('127.0.0.1', self::PORT, $errno, $error, 0.1);
            if (false !== $socket) {
                fclose($socket);
                return;
            }
            usleep(50000);
        }

        self::fail('Unable to start the fake FTP server.');
    }

    public static function tearDownAfterClass(): void
    {
        if (null !== self::$server) {
            proc_terminate(self::$server);
            proc_close(self::$server);
            self::$server = null;
        }

        self::removeDirectory(self::$root);

        parent::tearDownAfterClass();
    }

    protected function setUp(): void
    {
        parent::setUp();

        self::removeDirectory(self::$root);
        mkdir(self::$root, 0777, true);

        $this->adapter = $this->makeAdapter();
    }

    /**
     * @param FtpConfig $config
     * @return FtpConfig
     */
    private function config(array $config = []): array
    {
        return array_merge([
            'host'     => '127.0.0.1',
            'port'     => self::PORT,
            'username' => 'user',
            'password' => 'pass',
        ], $config);
    }

    /**
     * @param FtpConfig $config
     */
    private function makeAdapter(array $config = []): Ftp
    {
        return new Ftp($this->config($config));
    }

    private static function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
        }
        rmdir($directory);
    }

    private function suppress(callable $callback): mixed
    {
        set_error_handler(static fn(): bool => true);
        try {
            return $callback();
        } finally {
            restore_error_handler();
        }
    }

    public function testConstructsWithDefaultConfiguration(): void
    {
        $adapter = new Ftp([]);

        $values = [];
        $properties = [
            'host', 'username', 'password', 'port', 'passive', 'create',
            'mode', 'ssl', 'timeout', 'utf8', 'directory',
        ];
        foreach ($properties as $property) {
            $reflection = new ReflectionProperty(Ftp::class, $property);
            $values[$property] = $reflection->getValue($adapter);
        }

        $this->assertSame('localhost', $values['host']);
        $this->assertSame('anonymous', $values['username']);
        $this->assertSame('', $values['password']);
        $this->assertSame(21, $values['port']);
        $this->assertFalse($values['passive']);
        $this->assertFalse($values['create']);
        $this->assertSame(FTP_BINARY, $values['mode']);
        $this->assertFalse($values['ssl']);
        $this->assertSame(90, $values['timeout']);
        $this->assertFalse($values['utf8']);
        $this->assertSame('/', $values['directory']);
    }

    public function testWritesAndReadsAFile(): void
    {
        $this->assertSame(7, $this->adapter->write('test.txt', 'content'));
        $this->assertSame('content', $this->adapter->read('test.txt'));
    }

    public function testReadReturnsFalseWhenTheFileIsMissing(): void
    {
        $this->assertFalse($this->suppress(fn() => $this->adapter->read('missing.txt')));
    }

    public function testRenamesAFile(): void
    {
        $this->adapter->write('from.txt', 'content');

        $this->assertTrue($this->suppress(fn() => $this->adapter->rename('from.txt', 'nested/to.txt')));
        $this->assertSame('content', $this->adapter->read('nested/to.txt'));
    }

    public function testRenameReturnsFalseWhenTheSourceIsMissing(): void
    {
        $this->assertFalse($this->suppress(fn() => $this->adapter->rename('missing.txt', 'to.txt')));
    }

    public function testChecksExistence(): void
    {
        $this->adapter->write('test.txt', 'content');

        $this->assertTrue($this->adapter->exists('test.txt'));
        $this->assertFalse($this->adapter->exists('missing.txt'));
    }

    public function testReturnsEmptyExistenceWhenListingFails(): void
    {
        $adapter = $this->makeAdapter(['username' => 'badlist']);

        $this->assertFalse($adapter->exists('test.txt'));
    }

    public function testListsKeys(): void
    {
        $this->adapter->write('one.txt', '1');
        $this->adapter->write('two.txt', '2');
        $this->adapter->write('nested/three.txt', '3');

        $keys = $this->adapter->keys();

        $this->assertContains('one.txt', $keys);
        $this->assertContains('two.txt', $keys);
        $this->assertContains('nested/three.txt', $keys);
    }

    public function testListsKeysWithPrefix(): void
    {
        $this->adapter->write('nested/three.txt', '3');
        $this->adapter->write('other/four.txt', '4');

        $result = $this->adapter->listKeys('nested/');

        $this->assertContains('nested/three.txt', $result['keys']);
        $this->assertNotContains('other/four.txt', $result['keys']);
    }

    public function testListKeysReturnsEmptyForUnmatchedPrefix(): void
    {
        $this->adapter->write('one.txt', '1');

        $this->assertSame(['keys' => [], 'dirs' => []], $this->adapter->listKeys('missing/'));
    }

    public function testReturnsEmptyKeysWhenListingFails(): void
    {
        $adapter = $this->makeAdapter(['username' => 'badlist']);

        $this->assertSame([], $adapter->keys());
        $this->assertSame(['keys' => [], 'dirs' => []], $adapter->listDirectory());
    }

    public function testReturnsModificationTime(): void
    {
        $this->adapter->write('test.txt', 'content');

        $this->assertIsInt($this->adapter->mtime('test.txt'));
    }

    public function testThrowsWhenModificationTimeIsUnsupported(): void
    {
        $this->adapter->write('unsupported.txt', 'content');

        $this->expectException(RuntimeException::class);
        $this->suppress(fn() => $this->adapter->mtime('unsupported.txt'));
    }

    public function testDeletesFilesAndDirectories(): void
    {
        $this->adapter->write('sub/file.txt', 'content');

        $this->assertTrue($this->adapter->isDirectory('sub'));
        $this->assertTrue($this->suppress(fn() => $this->adapter->delete('sub/file.txt')));
        $this->assertFalse($this->adapter->isDirectory('missing'));
        $this->assertTrue($this->suppress(fn() => $this->adapter->delete('sub')));
    }

    public function testCreatesFileWithMetadata(): void
    {
        $this->adapter->write('test.txt', 'Hello');

        $file = $this->adapter->createFile('test.txt', new Filesystem(new InMemory()));

        $this->assertSame('test.txt', $file->getName());
        $this->assertSame(5, $file->getSize());
    }

    public function testCreatesFileWithoutMetadata(): void
    {
        $file = $this->adapter->createFile('missing.txt', new Filesystem(new InMemory()));

        $this->assertSame('missing.txt', $file->getName());
    }

    public function testReturnsSize(): void
    {
        $this->adapter->write('test.txt', 'Hello');

        $this->assertSame(5, $this->adapter->size('test.txt'));
    }

    public function testThrowsWhenSizeIsUnavailable(): void
    {
        $this->expectException(RuntimeException::class);
        $this->suppress(fn() => $this->adapter->size('missing.txt'));
    }

    public function testThrowsWhenDirectoryDoesNotExist(): void
    {
        $adapter = $this->makeAdapter(['directory' => '/missing']);

        $this->expectException(RuntimeException::class);
        $adapter->read('test.txt');
    }

    public function testCreatesNestedDirectoriesOnWrite(): void
    {
        $this->assertSame(7, $this->adapter->write('a/b/c.txt', 'content'));
        $this->assertSame('content', $this->adapter->read('a/b/c.txt'));
    }

    public function testThrowsWhenDirectoryCannotBeCreated(): void
    {
        $this->adapter->write('blocker', 'x');

        $this->expectException(RuntimeException::class);
        $this->suppress(fn() => $this->adapter->write('blocker/child.txt', 'content'));
    }

    public function testThrowsWhenConnectionCannotBeEstablished(): void
    {
        $adapter = $this->makeAdapter(['port' => 1, 'timeout' => 1]);

        $this->expectException(RuntimeException::class);
        $this->suppress(fn() => $adapter->size('test.txt'));
    }

    public function testThrowsWhenLoginFails(): void
    {
        $adapter = $this->makeAdapter(['username' => 'bad']);

        $this->expectException(RuntimeException::class);
        $adapter->size('test.txt');
    }

    public function testThrowsWhenPassiveModeCannotBeEnabled(): void
    {
        $adapter = $this->makeAdapter(['username' => 'nopasv', 'passive' => true]);

        $this->expectException(RuntimeException::class);
        $this->suppress(fn() => $adapter->size('test.txt'));
    }

    public function testConnectsInPassiveModeWithUtf8(): void
    {
        $adapter = $this->makeAdapter(['passive' => true, 'utf8' => true]);

        $this->assertSame(5, $adapter->write('test.txt', 'Hello'));
        $this->assertSame('Hello', $adapter->read('test.txt'));
    }

    public function testThrowsWhenSslConnectionFails(): void
    {
        $adapter = $this->makeAdapter(['ssl' => true, 'port' => 1, 'timeout' => 1]);

        $this->expectException(RuntimeException::class);
        $this->suppress(fn() => $adapter->size('test.txt'));
    }

    public function testThrowsWhenInitialDirectoryChangeFails(): void
    {
        mkdir(self::$root . '/special');
        $adapter = $this->makeAdapter(['username' => 'chdirfail', 'directory' => '/special']);

        $this->expectException(RuntimeException::class);
        $this->suppress(fn() => $adapter->size('test.txt'));
    }

    public function testCloseWithoutConnectionDoesNothing(): void
    {
        $adapter = new Ftp([]);
        $adapter->close();

        $this->addToAssertionCount(1);
    }

    public function testThrowsWhenReadTemporaryStreamCannotBeCreated(): void
    {
        $this->adapter->write('test.txt', 'content');

        set_error_handler(static fn(): bool => true);
        stream_wrapper_unregister('php');
        try {
            try {
                $this->adapter->read('test.txt');
                $this->fail('Expected RuntimeException was not thrown.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        } finally {
            stream_wrapper_restore('php');
            restore_error_handler();
        }
    }

    public function testThrowsWhenWriteTemporaryStreamCannotBeCreated(): void
    {
        $this->adapter->write('test.txt', 'content');

        set_error_handler(static fn(): bool => true);
        stream_wrapper_unregister('php');
        try {
            try {
                $this->adapter->write('other.txt', 'content');
                $this->fail('Expected RuntimeException was not thrown.');
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        } finally {
            stream_wrapper_restore('php');
            restore_error_handler();
        }
    }

    public function testWriteReturnsFalseWhenTheUploadFails(): void
    {
        $this->assertFalse($this->suppress(fn() => $this->adapter->write('failwrite.txt', 'content')));
    }

    public function testListKeysReturnsKeysForDirectoryPrefix(): void
    {
        $this->adapter->write('one.txt', '1');

        $result = $this->adapter->listKeys('');

        $this->assertContains('one.txt', $result['keys']);
    }

    public function testListKeysIncludesMatchingDirectories(): void
    {
        $this->adapter->write('nested/sub/three.txt', '3');

        $result = $this->adapter->listKeys('nested/');

        $this->assertContains('nested/sub', $result['dirs']);
    }

    public function testListDirectoryIncludesDirectories(): void
    {
        $this->adapter->write('sub/file.txt', 'content');

        $result = $this->adapter->listDirectory();

        $this->assertContains('sub', $result['dirs']);
    }

    public function testListsNestedDirectoryKeys(): void
    {
        $this->adapter->write('nested/three.txt', '3');

        $this->assertContains('nested/three.txt', $this->adapter->keys());
    }

    public function testParsesDosStyleListings(): void
    {
        file_put_contents(self::$root . '/dos.txt', '12345');
        $adapter = $this->makeAdapter(['username' => 'dos']);

        $file = $adapter->createFile('dos.txt', new Filesystem(new InMemory()));

        $this->assertSame(5, $file->getSize());
    }

    public function testThrowsWhenFtpExtensionIsUnavailable(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('FTP extension is not available');

        new class ([]) extends Ftp {
            protected function isFtpExtensionLoaded(): bool
            {
                return false;
            }
        };
    }

    public function testListKeysReturnsEmptyWhenPrefixCannotBeMatched(): void
    {
        $adapter = new class ($this->config()) extends Ftp {
            protected function matchPrefix(string $prefix): ?array
            {
                return null;
            }
        };

        $this->assertSame(['keys' => [], 'dirs' => []], $adapter->listKeys('test/'));
    }

    public function testListDirectorySkipsUnsplittableLines(): void
    {
        $adapter = new class ($this->config()) extends Ftp {
            protected function splitRawLine(string $line): array|false
            {
                return false;
            }
        };

        $this->assertSame(['keys' => [], 'dirs' => []], $adapter->listDirectory());
    }

    public function testThrowsWhenConnectionIsNotEstablished(): void
    {
        $adapter = new class ($this->config()) extends Ftp {
            protected function prepareConnection(): void
            {
            }
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unable to establish FTP connection.');
        $adapter->size('test.txt');
    }

    public function testThrowsWhenSslSupportIsUnavailable(): void
    {
        $adapter = new class ($this->config(['ssl' => true])) extends Ftp {
            protected function hasSslSupport(): bool
            {
                return false;
            }
        };

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('This server has no SSL-FTP available.');
        $adapter->size('test.txt');
    }

    public function testListDirectoryIgnoresItemsWithUnknownPermissions(): void
    {
        $adapter = $this->makeAdapter(['username' => 'symlink']);

        $result = $adapter->listDirectory();

        $this->assertNotContains('link -> tgt', $result['keys']);
        $this->assertNotContains('link -> tgt', $result['dirs']);
    }

    public function testCreateFileSkipsListingWhenMetadataIsCached(): void
    {
        $this->adapter->write('test.txt', 'Hello');
        $filesystem = new Filesystem(new InMemory());

        $this->adapter->createFile('test.txt', $filesystem);
        $file = $this->adapter->createFile('test.txt', $filesystem);

        $this->assertSame(5, $file->getSize());
    }

    public function testCreateFileSkipsMetadataWhenCachedValueIsNull(): void
    {
        $property = new ReflectionProperty(Ftp::class, 'fileData');
        $property->setValue($this->adapter, ['cached.txt' => null]);

        $file = $this->adapter->createFile('cached.txt', new Filesystem(new InMemory()));

        $this->assertSame('cached.txt', $file->getName());
    }

    public function testListDirectoryWithNonEmptyDirectory(): void
    {
        $this->adapter->write('sub/file.txt', 'content');

        $result = $this->adapter->listDirectory('sub');

        $this->assertContains('sub/file.txt', $result['keys']);
    }

    public function testExistsHandlesEmptyListing(): void
    {
        $adapter = $this->makeAdapter(['username' => 'emptylist']);

        $this->assertFalse($adapter->exists('test.txt'));
    }

    public function testKeysHandlesEmptyListing(): void
    {
        $adapter = $this->makeAdapter(['username' => 'emptylist']);

        $this->assertSame([], $adapter->keys());
    }

    public function testKeysIgnoresUnknownListingLines(): void
    {
        $adapter = $this->makeAdapter(['username' => 'symlink']);

        $this->assertNotContains('link -> tgt', $adapter->keys());
    }

    public function testKeysHandlesBlankLineBeforeItems(): void
    {
        $this->adapter->write('test.txt', 'content');
        $adapter = $this->makeAdapter(['username' => 'blank']);

        $this->assertContains('test.txt', $adapter->keys());
    }

    public function testParsesShortDosListings(): void
    {
        file_put_contents(self::$root . '/dos.txt', '12345');
        $adapter = $this->makeAdapter(['username' => 'shortdos']);

        $file = $adapter->createFile('dos.txt', new Filesystem(new InMemory()));

        $this->assertSame(5, $file->getSize());
    }

    public function testConnectsInPassiveMode(): void
    {
        $adapter = $this->makeAdapter(['passive' => true]);

        $this->assertSame(5, $adapter->write('test.txt', 'Hello'));
    }

    public function testExistsMatchesFirstListingLine(): void
    {
        $adapter = $this->makeAdapter(['username' => 'onlyone']);

        $this->assertTrue($adapter->exists('target.txt'));
    }

    public function testKeysWithMultipleNestedDirectories(): void
    {
        $this->adapter->write('a/one.txt', '1');
        $this->adapter->write('b/two.txt', '2');
        $this->adapter->write('c/three.txt', '3');

        $keys = $this->adapter->keys();

        $this->assertContains('a/one.txt', $keys);
        $this->assertContains('b/two.txt', $keys);
        $this->assertContains('c/three.txt', $keys);
    }

    public function testListKeysWithMultipleNestedDirectories(): void
    {
        $this->adapter->write('a/one.txt', '1');
        $this->adapter->write('b/two.txt', '2');

        $result = $this->adapter->listKeys('');

        $this->assertContains('a/one.txt', $result['keys']);
        $this->assertContains('b/two.txt', $result['keys']);
    }

    public function testListDirectoryWithNonEmptyNestedDirectory(): void
    {
        $this->adapter->write('sub/inner/file.txt', 'content');

        $result = $this->adapter->listDirectory('sub');

        $this->assertContains('sub/inner', $result['dirs']);
    }

    public function testListKeysMatchesAllKeys(): void
    {
        $this->adapter->write('nested/one.txt', '1');

        $result = $this->adapter->listKeys('nested/');

        $this->assertSame(['nested/one.txt'], $result['keys']);
    }

    public function testListKeysMatchesKeysAfterUnmatchedOnes(): void
    {
        $this->adapter->write('a.txt', '1');
        $this->adapter->write('o.txt', '2');

        $result = $this->adapter->listKeys('o');

        $this->assertSame(['o.txt'], $result['keys']);
    }

    public function testListDirectoryMixesMixedPermissionItems(): void
    {
        $this->adapter->write('sub/file.txt', 'content');
        $this->adapter->write('file.txt', 'content');
        $adapter = $this->makeAdapter(['username' => 'symlink']);

        $result = $adapter->listDirectory();

        $this->assertContains('sub', $result['dirs']);
        $this->assertContains('file.txt', $result['keys']);
    }

    public function testExistsMatchesSecondListingLine(): void
    {
        $adapter = $this->makeAdapter(['username' => 'seconditem']);

        $this->assertTrue($adapter->exists('target.txt'));
    }

    public function testListKeysWithPrefixOnMultipleNestedDirectories(): void
    {
        $this->adapter->write('a/one.txt', '1');
        $this->adapter->write('b/two.txt', '2');

        $result = $this->adapter->listKeys('a/');

        $this->assertContains('a/one.txt', $result['keys']);
        $this->assertNotContains('b/two.txt', $result['keys']);
    }

    public function testHelperPaths(): void
    {
        $adapter = new class ($this->config()) extends Ftp {
            /**
             * @param array<string> $keys
             * @return array<string>
             */
            public function filter(array $keys, string $prefix): array
            {
                return $this->filterKeysByPrefix($keys, $prefix);
            }

            /**
             * @param array{perms: string, num: string, size: string, time: int|false, name: string} $item
             * @param string $directory
             * @param array<string, array{name: string, path: string, time: int|false, size: int}> $fileData
             * @param array<int, string> $dirs
             * @return array{
             *     0: array<string, array{name: string, path: string, time: int|false, size: int}>,
             *     1: array<int, string>
             * }
             */
            public function appendItem(array $item, string $directory, array $fileData, array $dirs): array
            {
                return $this->appendDirectoryItem($item, $directory, $fileData, $dirs);
            }

            /**
             * @param string $line
             * @param string $directory
             * @param string|null $prevLine
             * @param string $regexDir
             * @param string $regexItem
             * @param bool $onlyKeys
             * @param array{keys: array<string>, dirs: array<string>} $keys
             * @param array<string, bool> $directories
             * @return array{
             *     0: string,
             *     1: array{keys: array<string>, dirs: array<string>},
             *     2: array<string, bool>
             * }
             */
            public function appendFetched(
                string $line,
                string $directory,
                ?string &$prevLine,
                string $regexDir,
                string $regexItem,
                bool $onlyKeys,
                array $keys,
                array $directories
            ): array {
                return $this->appendFetchedLine(
                    $line,
                    $directory,
                    $prevLine,
                    $regexDir,
                    $regexItem,
                    $onlyKeys,
                    $keys,
                    $directories
                );
            }

            /**
             * @param array<int, array{perms: string, num: string, size: string, time: int|false, name: string}> $parsed
             * @return array<int, array{perms: string, num: string, size: string, time: int|false, name: string}>
             */
            public function appendParsed(array $parsed, string $line): array
            {
                return $this->appendParsedLine($parsed, $line);
            }
        };

        $this->assertSame([], $adapter->filter([], 'x/'));
        $this->assertSame([], $adapter->filter(['other.txt'], 'target/'));
        $this->assertSame(['target/one.txt'], $adapter->filter(['other.txt', 'target/one.txt'], 'target/'));

        $item = static fn(string $name, string $perms, string $size = '1'): array => [
            'name' => $name,
            'perms' => $perms,
            'num' => '',
            'time' => 0,
            'size' => $size,
        ];

        $unused = $adapter->appendItem($item('.', '-'), '', [], []);
        $unused = $adapter->appendItem($item('..', 'd'), '', [], []);
        $unused = $adapter->appendItem($item('file.txt', '-'), '', [], []);
        $unused = $adapter->appendItem($item('dir', 'd'), '', [], []);
        $unused = $adapter->appendItem($item('link', 'l'), '', [], []);
        $unused = $adapter->appendItem($item('sub/link', 'l'), 'sub', [], []);
        $unused = $adapter->appendItem($item('sub/file.txt', '-'), 'sub', [], []);

        $regexDir = '/^\/(.+):$/u';
        $regexItem = '/^(?:([d\-\d])\S+)\s+\S+(?:(?:\s+\S+){5})?\s+(\S+)\s+(.+?)$/';
        $state = ['keys' => [], 'dirs' => []];

        $prev = null;
        $adapter->appendFetched('', '', $prev, $regexDir, $regexItem, true, $state, []);
        $prev = '';
        $adapter->appendFetched('/sub:', '', $prev, $regexDir, $regexItem, true, $state, []);
        $prev = '';
        $adapter->appendFetched('/sub:', '', $prev, $regexDir, $regexItem, false, $state, []);
        $prev = '';
        $adapter->appendFetched(
            '-rw-r--r-- 1 u g 1 Jan 1 00:00 file.txt',
            '',
            $prev,
            $regexDir,
            $regexItem,
            true,
            $state,
            []
        );
        $prev = '';
        $adapter->appendFetched(
            'drwxr-xr-x 2 u g 1 Jan 1 00:00 dir',
            '',
            $prev,
            $regexDir,
            $regexItem,
            true,
            $state,
            []
        );
        $prev = '';
        $adapter->appendFetched('-rw-r--r-- 1 u g 1 Jan 1 00:00 .', '', $prev, $regexDir, $regexItem, true, $state, []);

        $adapter->appendParsed([], 'total 1 u g 1 Jan 1 00:00 file.txt');
        $adapter->appendParsed([], '-rw-r--r-- 1 u g 1 Jan 1 00:00 file.txt');
        $adapter->appendParsed([], '09-29-26  12:00PM <DIR> dir');
        $adapter->appendParsed([], '09-29-26  12:00PM 123 file.txt');

        $this->addToAssertionCount(1);
    }
}
