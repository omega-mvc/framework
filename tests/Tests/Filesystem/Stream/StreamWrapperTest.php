<?php

declare(strict_types=1);

namespace Tests\Filesystem\Stream;

use InvalidArgumentException;
use Omega\Filesystem\Filesystem;
use Omega\Filesystem\FilesystemMap;
use Omega\Filesystem\Stream\StreamInterface;
use Omega\Filesystem\Stream\StreamMode;
use Omega\Filesystem\Stream\StreamWrapper;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use Tests\TestCase;

#[CoversClass(StreamWrapper::class)]
final class StreamWrapperTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $map = new FilesystemMap();
        $map->set('omega', $this->createStub(Filesystem::class));
        StreamWrapper::setFilesystemMap($map);
    }

    public function testGetFilesystemMapReturnsSetMap(): void
    {
        $this->assertInstanceOf(FilesystemMap::class, StreamWrapper::getFilesystemMap());

        $other = new FilesystemMap();
        StreamWrapper::setFilesystemMap($other);

        $this->assertSame($other, StreamWrapper::getFilesystemMap());
    }

    public function testGetFilesystemMapCreatesMapWhenNull(): void
    {
        $property = new \ReflectionProperty(StreamWrapper::class, 'filesystemMap');
        $property->setValue(null, null);

        $map = StreamWrapper::getFilesystemMap();

        $this->assertInstanceOf(FilesystemMap::class, $map);
        $this->assertSame($map, StreamWrapper::getFilesystemMap());
    }

    public function testRegisterRegistersAndUnregistersScheme(): void
    {
        $scheme = 'omegatestwrap';
        if (\in_array($scheme, \stream_get_wrappers(), true)) {
            \stream_wrapper_unregister($scheme);
        }

        try {
            StreamWrapper::register($scheme);
            $this->assertContains($scheme, \stream_get_wrappers());

            StreamWrapper::register($scheme);
            $this->assertContains($scheme, \stream_get_wrappers());
        } finally {
            if (\in_array($scheme, \stream_get_wrappers(), true)) {
                \stream_wrapper_unregister($scheme);
            }
        }
    }

    public function testRegisterThrowsWhenRegistrationFails(): void
    {
        \set_error_handler(static fn (): bool => true);
        try {
            $this->expectException(RuntimeException::class);
            StreamWrapper::register('bad scheme');
        } finally {
            \restore_error_handler();
        }
    }

    public function testDelegatesAllStreamOperations(): void
    {
        $resource = \fopen('php://memory', 'r+');
        if (false === $resource) {
            throw new RuntimeException('Cannot open memory stream');
        }
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('open')->willReturn(true);
        $stream->method('read')->willReturn('Hello');
        $stream->method('write')->willReturn(5);
        $stream->method('close')->willReturn(true);
        $stream->method('flush')->willReturn(true);
        $stream->method('seek')->willReturn(true);
        $stream->method('tell')->willReturn(3);
        $stream->method('eof')->willReturn(false);
        $stream->method('stat')->willReturn(['size' => 5]);
        $stream->method('cast')->willReturn($resource);

        $wrapper = new StreamWrapperStub();
        $wrapper->streamToReturn = $stream;

        $this->assertTrue($wrapper->stream_open('omega://omega/test.txt', 'r'));
        $this->assertSame('Hello', $wrapper->stream_read(5));
        $this->assertSame(5, $wrapper->stream_write('Hello'));
        $wrapper->stream_close();
        $this->assertTrue($wrapper->stream_flush());
        $this->assertTrue($wrapper->stream_seek(1));
        $this->assertSame(3, $wrapper->stream_tell());
        $this->assertFalse($wrapper->stream_eof());
        $this->assertSame(['size' => 5], $wrapper->stream_stat());
        $this->assertSame($resource, $wrapper->stream_cast(STREAM_CAST_AS_STREAM));

        \fclose($resource);
    }

    public function testCreateStreamBuildsKeyWithQueryAndFragment(): void
    {
        $stream = $this->createStub(StreamInterface::class);
        $fs = $this->createMock(Filesystem::class);
        $fs->expects($this->once())
            ->method('createStream')
            ->with('dir/file.txt?query=1#frag')
            ->willReturn($stream);
        $map = new FilesystemMap();
        $map->set('omega', $fs);
        StreamWrapper::setFilesystemMap($map);

        $wrapper = new ExposedStreamWrapper();

        $this->assertSame($stream, $wrapper->exposeCreateStream('omega://omega/dir/file.txt?query=1#frag'));
    }

    public function testCreateStreamBuildsKeyFromPathOnly(): void
    {
        $stream = $this->createStub(StreamInterface::class);
        $fs = $this->createMock(Filesystem::class);
        $fs->expects($this->once())
            ->method('createStream')
            ->with('test.txt')
            ->willReturn($stream);
        $map = new FilesystemMap();
        $map->set('omega', $fs);
        StreamWrapper::setFilesystemMap($map);

        $wrapper = new ExposedStreamWrapper();

        $this->assertSame($stream, $wrapper->exposeCreateStream('omega://omega/test.txt'));
    }

    public function testCreateStreamBuildsKeyWithQueryOnly(): void
    {
        $stream = $this->createStub(StreamInterface::class);
        $fs = $this->createMock(Filesystem::class);
        $fs->expects($this->once())
            ->method('createStream')
            ->with('test.txt?x=1')
            ->willReturn($stream);
        $map = new FilesystemMap();
        $map->set('omega', $fs);
        StreamWrapper::setFilesystemMap($map);

        $wrapper = new ExposedStreamWrapper();

        $this->assertSame($stream, $wrapper->exposeCreateStream('omega://omega/test.txt?x=1'));
    }

    public function testCreateStreamBuildsKeyWithFragmentOnly(): void
    {
        $stream = $this->createStub(StreamInterface::class);
        $fs = $this->createMock(Filesystem::class);
        $fs->expects($this->once())
            ->method('createStream')
            ->with('test.txt#frag')
            ->willReturn($stream);
        $map = new FilesystemMap();
        $map->set('omega', $fs);
        StreamWrapper::setFilesystemMap($map);

        $wrapper = new ExposedStreamWrapper();

        $this->assertSame($stream, $wrapper->exposeCreateStream('omega://omega/test.txt#frag'));
    }

    public function testCreateStreamBuildsKeyFromQueryWithoutPath(): void
    {
        $stream = $this->createStub(StreamInterface::class);
        $fs = $this->createMock(Filesystem::class);
        $fs->expects($this->once())
            ->method('createStream')
            ->with('?x=1')
            ->willReturn($stream);
        $map = new FilesystemMap();
        $map->set('omega', $fs);
        StreamWrapper::setFilesystemMap($map);

        $wrapper = new ExposedStreamWrapper();

        $this->assertSame($stream, $wrapper->exposeCreateStream('omega://omega?x=1'));
    }

    public function testCreateStreamBuildsKeyFromFragmentWithoutPath(): void
    {
        $stream = $this->createStub(StreamInterface::class);
        $fs = $this->createMock(Filesystem::class);
        $fs->expects($this->once())
            ->method('createStream')
            ->with('#frag')
            ->willReturn($stream);
        $map = new FilesystemMap();
        $map->set('omega', $fs);
        StreamWrapper::setFilesystemMap($map);

        $wrapper = new ExposedStreamWrapper();

        $this->assertSame($stream, $wrapper->exposeCreateStream('omega://omega#frag'));
    }

    public function testCreateStreamBuildsKeyFromQueryAndFragmentWithoutPath(): void
    {
        $stream = $this->createStub(StreamInterface::class);
        $fs = $this->createMock(Filesystem::class);
        $fs->expects($this->once())
            ->method('createStream')
            ->with('?x=1#frag')
            ->willReturn($stream);
        $map = new FilesystemMap();
        $map->set('omega', $fs);
        StreamWrapper::setFilesystemMap($map);

        $wrapper = new ExposedStreamWrapper();

        $this->assertSame($stream, $wrapper->exposeCreateStream('omega://omega?x=1#frag'));
    }

    public function testCreateStreamThrowsWhenPathIsMissing(): void
    {
        $wrapper = new ExposedStreamWrapper();

        $this->expectException(InvalidArgumentException::class);
        $wrapper->exposeCreateStream('omega://omega');
    }

    public function testCreateStreamThrowsWhenDomainIsMissing(): void
    {
        $wrapper = new ExposedStreamWrapper();

        $this->expectException(InvalidArgumentException::class);
        $wrapper->exposeCreateStream('omega:///test.txt');
    }

    public function testCreateStreamThrowsForUnparseablePath(): void
    {
        $wrapper = new ExposedStreamWrapper();

        $this->expectException(InvalidArgumentException::class);
        $wrapper->exposeCreateStream('http:///');
    }

    public function testCreateStreamModeReturnsStreamMode(): void
    {
        $mode = (new ExposedStreamWrapper())->exposeCreateStreamMode('r+');

        $this->assertInstanceOf(StreamMode::class, $mode);
        $this->assertSame('r+', $mode->getMode());
    }

    public function testUrlStatOpensStreamAndReturnsStat(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->expects($this->once())
            ->method('open')
            ->with($this->callback(static fn (StreamMode $mode): bool => 'r+' === $mode->getMode()))
            ->willReturn(true);
        $stream->method('stat')->willReturn(['size' => 5]);

        $wrapper = new StreamWrapperStub();
        $wrapper->streamToReturn = $stream;

        $this->assertSame(['size' => 5], $wrapper->url_stat('omega://omega/test.txt', 0));
    }

    public function testUrlStatSkipsOpenForLinkFlag(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->expects($this->never())->method('open');
        $stream->method('stat')->willReturn(false);

        $wrapper = new StreamWrapperStub();
        $wrapper->streamToReturn = $stream;

        $this->assertFalse($wrapper->url_stat('omega://omega/test.txt', STREAM_URL_STAT_LINK));
    }

    public function testUrlStatRethrowsWhenErrorsAreNotSuppressed(): void
    {
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('open')->willThrowException(new RuntimeException('open failed'));

        $wrapper = new StreamWrapperStub();
        $wrapper->streamToReturn = $stream;

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('open failed');

        $wrapper->url_stat('omega://omega/test.txt', 0);
    }

    public function testUrlStatSuppressesExceptionWithQuietFlag(): void
    {
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('open')->willThrowException(new RuntimeException('open failed'));
        $stream->method('stat')->willReturn(false);

        $wrapper = new StreamWrapperStub();
        $wrapper->streamToReturn = $stream;

        $this->assertFalse($wrapper->url_stat('omega://omega/test.txt', STREAM_URL_STAT_QUIET));
    }

    public function testUnlinkReturnsStreamResult(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->expects($this->once())
            ->method('open')
            ->with($this->callback(static fn (StreamMode $mode): bool => 'w+' === $mode->getMode()))
            ->willReturn(true);
        $stream->method('unlink')->willReturn(true);

        $wrapper = new StreamWrapperStub();
        $wrapper->streamToReturn = $stream;

        $this->assertTrue($wrapper->unlink('omega://omega/test.txt'));
    }

    public function testUnlinkReturnsFalseWhenOpenThrows(): void
    {
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('open')->willThrowException(new RuntimeException('open failed'));

        $wrapper = new StreamWrapperStub();
        $wrapper->streamToReturn = $stream;

        $this->assertFalse($wrapper->unlink('omega://omega/test.txt'));
    }
}
