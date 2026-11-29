<?php

declare(strict_types=1);

namespace Tests\Filesystem\Adapter\Amazon;

use AsyncAws\Core\Configuration;
use AsyncAws\SimpleS3\SimpleS3Client;
use Aws\Result;
use Aws\S3\S3Client;
use DateTimeImmutable;
use LogicException;
use Omega\Filesystem\Adapter\Amazon\AbstractAmazonS3;
use Omega\Filesystem\Adapter\Amazon\AsyncAwsS3;
use Omega\Filesystem\Adapter\Amazon\AwsS3;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;
use RuntimeException;
use stdClass;
use Tests\TestCase;

#[CoversClass(AbstractAmazonS3::class)]
#[CoversClass(AwsS3::class)]
#[CoversClass(AsyncAwsS3::class)]
final class AmazonS3Test extends TestCase
{
    /**
     * @param array<string, mixed> $extra
     *
     * @return array{
     *   bucket: string,
     *   key: string,
     *   secret: string,
     *   detectContentType: bool,
     *   options: array{acl: string, directory: string, create: bool},
     * }&array<string, mixed>
     */
    private function config(array $extra = []): array
    {
        /** @var array{
         *   bucket: string,
         *   key: string,
         *   secret: string,
         *   detectContentType: bool,
         *   options: array{acl: string, directory: string, create: bool},
         * }&array<string, mixed> $config
         */
        $config = array_merge([
            'bucket'            => 'bucket',
            'key'               => 'key',
            'secret'            => 'secret',
            'detectContentType' => false,
            'options'           => [
                'acl'       => 'private',
                'directory' => 'root',
                'create'    => true,
            ],
        ], $extra);

        return $config;
    }

    /**
     * @template T of ExposedAwsS3|ExposedAsyncAwsS3
     * @param class-string<T>      $class
     * @param array<string, mixed> $config
     * @return T
     */
    private function adapter(
        string $class,
        ServiceStub $service,
        array $config = []
    ): ExposedAwsS3|ExposedAsyncAwsS3 {
        $service->returns += [
            'doesBucketExist' => true,
            'bucketExists'    => new AsyncResultStub(success: true),
            'getIterator'     => [],
        ];
        /** @var T $adapter */
        $adapter = new $class($this->config($config));
        (new ReflectionProperty(AbstractAmazonS3::class, 'service'))->setValue($adapter, $service);

        return $adapter;
    }

    public function testConstructorRequiresBucket(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The bucket name must be provided in the configuration.');

        /** @phpstan-ignore argument.type */
        new AwsS3(['key' => 'key', 'secret' => 'secret']);
    }

    public function testConstructorRequiresKeyAndSecret(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Both key and secret must be provided in the configuration.');

        /** @phpstan-ignore argument.type */
        new AsyncAwsS3(['bucket' => 'bucket']);
    }

    public function testConstructorsCreateRealClientsAndStoreOptions(): void
    {
        $aws = new ExposedAwsS3($this->config(['region' => 'eu-west-1', 'token' => 'token']));
        $async = new ExposedAsyncAwsS3($this->config(['region' => 'eu-west-1', 'token' => 'token']));

        $this->assertInstanceOf(S3Client::class, $aws->serviceForTest());
        $this->assertInstanceOf(SimpleS3Client::class, $async->serviceForTest());
        $options = (new ReflectionProperty(AbstractAmazonS3::class, 'options'))->getValue($aws);
        $this->assertIsArray($options);
        $this->assertSame('private', $options['acl']);
    }

    public function testAsyncClientRejectsInvalidCredentials(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid S3 client credentials provided.');

        $config = $this->config();
        $config['key'] = 123;
        // @phpstan-ignore argument.type
        new AsyncAwsS3($config);
    }

    public function testMetadataAndKeys(): void
    {
        $service = new ServiceStub([
            'getIterator' => [
                new Result(['Key' => 'root/a.txt']),
                new Result(['Key' => 'root/b.txt']),
            ],
        ]);
        $adapter = $this->adapter(ExposedAwsS3::class, $service);

        $adapter->setMetadata('a.txt', ['contentType' => 'text/plain']);
        $adapter->setMetadata('b.txt', ['foo' => 'bar']);

        $this->assertSame(['ContentType' => 'text/plain'], $adapter->getMetadata('a.txt'));
        $this->assertSame(['foo' => 'bar'], $adapter->getMetadata('b.txt'));
        $this->assertSame([], $adapter->getMetadata('missing.txt'));
        $this->assertSame(['a.txt', 'b.txt'], $adapter->keys());
    }

    public function testGetOptionsMergesOptionsMetadataAndComputedKey(): void
    {
        $adapter = $this->adapter(ExposedAwsS3::class, new ServiceStub());
        $adapter->setMetadata('a.txt', ['ContentType' => 'text/plain']);

        $options = $adapter->optionsFor('a.txt', ['Body' => 'hello']);

        $this->assertSame('private', $options['ACL']);
        $this->assertSame('bucket', $options['Bucket']);
        $this->assertSame('root/a.txt', $options['Key']);
        $this->assertSame('hello', $options['Body']);
        $this->assertSame('text/plain', $options['ContentType']);
        $this->assertSame('root', $options['directory']);
    }

    public function testComputePathAndKeyWithAndWithoutDirectory(): void
    {
        $adapter = $this->adapter(ExposedAwsS3::class, new ServiceStub());

        $this->assertSame('root/a.txt', $adapter->pathFor('a.txt'));
        $this->assertSame('a.txt', $adapter->keyFor('root/a.txt'));

        (new ReflectionProperty(AbstractAmazonS3::class, 'options'))->setValue($adapter, ['directory' => '']);
        $this->assertSame('a.txt', $adapter->pathFor('a.txt'));

        (new ReflectionProperty(AbstractAmazonS3::class, 'options'))->setValue($adapter, ['directory' => 123]);
        $this->assertSame('a.txt', $adapter->pathFor('a.txt'));
        $this->assertSame('/full/a.txt', $adapter->keyFor('/full/a.txt'));
    }

    public function testGuessContentType(): void
    {
        $adapter = $this->adapter(ExposedAwsS3::class, new ServiceStub());

        $this->assertSame('text/plain', $adapter->mimeFor('plain text content'));
    }

    public function testAwsReadReturnsBodyAndStoresContentType(): void
    {
        $service = new ServiceStub([
            'getObject' => new Result(['ContentType' => 'text/plain', 'Body' => 'hello']),
        ]);
        $adapter = $this->adapter(ExposedAwsS3::class, $service);

        $this->assertSame('hello', $adapter->read('a.txt'));
        $this->assertSame('text/plain', $adapter->getMetadata('a.txt')['ContentType']);
    }

    public function testAwsReadRejectsNonStringBody(): void
    {
        $service = new ServiceStub(['getObject' => new Result(['Body' => 123])]);
        $adapter = $this->adapter(ExposedAwsS3::class, $service);

        $this->assertFalse($adapter->read('a.txt'));
    }

    public function testAwsReadReturnsFalseOnException(): void
    {
        $service = new ServiceStub([], ['getObject']);
        $adapter = $this->adapter(ExposedAwsS3::class, $service);

        $this->assertFalse($adapter->read('a.txt'));
    }

    public function testAwsWriteReturnsWrittenSizeAndDetectsContentType(): void
    {
        $service = new ServiceStub();
        $adapter = $this->adapter(ExposedAwsS3::class, $service, ['detectContentType' => true]);

        $this->assertSame(11, $adapter->write('a.txt', 'hello world'));
        $call = $service->calls['putObject'][0][0];
        $this->assertIsArray($call);
        $this->assertSame('text/plain', $call['ContentType']);
    }

    public function testAwsWriteUsesMetadataContentType(): void
    {
        $service = new ServiceStub();
        $adapter = $this->adapter(ExposedAwsS3::class, $service, ['detectContentType' => true]);
        $adapter->setMetadata('a.txt', ['ContentType' => 'application/json']);

        $this->assertSame(2, $adapter->write('a.txt', '{}'));
        $call = $service->calls['putObject'][0][0];
        $this->assertIsArray($call);
        $this->assertSame('application/json', $call['ContentType']);
    }

    public function testAwsWriteReturnsFalseOnException(): void
    {
        $adapter = $this->adapter(ExposedAwsS3::class, new ServiceStub([], ['putObject']));

        $this->assertFalse($adapter->write('a.txt', 'hello'));
    }

    public function testAwsExists(): void
    {
        $adapter = $this->adapter(ExposedAwsS3::class, new ServiceStub(['doesObjectExist' => true]));

        $this->assertTrue($adapter->exists('a.txt'));
    }

    public function testAwsMtime(): void
    {
        $service = new ServiceStub(['headObject' => new Result(['LastModified' => '2024-01-02 03:04:05'])]);
        $adapter = $this->adapter(ExposedAwsS3::class, $service);

        $this->assertSame(strtotime('2024-01-02 03:04:05'), $adapter->mtime('a.txt'));

        $service->returns['headObject'] = new Result();
        $this->assertFalse($adapter->mtime('a.txt'));

        $service->throws[] = 'headObject';
        $this->assertFalse($adapter->mtime('a.txt'));
    }

    public function testAwsSize(): void
    {
        $service = new ServiceStub(['headObject' => new Result(['ContentLength' => 42])]);
        $adapter = $this->adapter(ExposedAwsS3::class, $service);

        $this->assertSame(42, $adapter->size('a.txt'));

        $service->returns['headObject'] = new Result();
        $this->assertFalse($adapter->size('a.txt'));

        $service->throws[] = 'headObject';
        $this->assertFalse($adapter->size('a.txt'));
    }

    public function testAwsListKeysWithPrefixAndWithout(): void
    {
        $service = new ServiceStub([
            'getIterator' => [
                new Result(['Key' => 'root/a.txt']),
                new stdClass(),
                new Result(['Key' => 123]),
            ],
        ]);
        $adapter = $this->adapter(ExposedAwsS3::class, $service);

        $this->assertSame(['keys' => ['a.txt'], 'dirs' => []], $adapter->listKeys('pre'));
        $call0 = $service->calls['getIterator'][0][1];
        $this->assertIsArray($call0);
        $this->assertSame('root/pre', $call0['Prefix']);
        $adapter->listKeys();
        $call1 = $service->calls['getIterator'][1][1];
        $this->assertIsArray($call1);
        $this->assertSame('root', $call1['Prefix']);

        $emptyDirService = new ServiceStub(['getIterator' => []]);
        $emptyDir = $this->adapter(ExposedAwsS3::class, $emptyDirService, [
            'options' => ['acl' => 'private', 'directory' => '', 'create' => true],
        ]);
        $emptyDir->listKeys();
        $call = $emptyDirService->calls['getIterator'][0][1];
        $this->assertIsArray($call);
        $this->assertArrayNotHasKey('Prefix', $call);

        $badDirService = new ServiceStub(['getIterator' => []]);
        $badDir        = $this->adapter(ExposedAwsS3::class, $badDirService);
        (new ReflectionProperty(AbstractAmazonS3::class, 'options'))->setValue($badDir, ['directory' => 123]);
        $badDir->listKeys();
        $call = $badDirService->calls['getIterator'][0][1];
        $this->assertIsArray($call);
        $this->assertArrayNotHasKey('Prefix', $call);
    }

    public function testAwsIsDirectory(): void
    {
        $service = new ServiceStub(['listObjects' => ['Contents' => [new Result()]]]);
        $adapter = $this->adapter(ExposedAwsS3::class, $service);

        $this->assertTrue($adapter->isDirectory('dir'));
        $call = $service->calls['listObjects'][0][0];
        $this->assertIsArray($call);
        $this->assertSame('root/dir/', $call['Prefix']);

        $service->returns['listObjects'] = ['Contents' => []];
        $this->assertFalse($adapter->isDirectory('dir'));

        $service->returns['listObjects'] = [];
        $this->assertFalse($adapter->isDirectory('dir'));

        $service->returns['listObjects'] = ['Contents' => 123];
        $this->assertFalse($adapter->isDirectory('dir'));
    }

    public function testAwsEnsureBucketExists(): void
    {
        $service = new ServiceStub(['doesBucketExist' => true, 'getRegion' => 'us-west-2']);
        $adapter = $this->adapter(ExposedAwsS3::class, $service);

        $this->assertTrue($adapter->ensure());
        $this->assertTrue($adapter->ensure());
        $service->returns['doesBucketExist'] = false;
        (new ReflectionProperty(AbstractAmazonS3::class, 'bucketExists'))->setValue($adapter, false);
        $this->assertTrue($adapter->ensure());
        $createCall = $service->calls['createBucket'][0][0];
        $this->assertIsArray($createCall);
        $this->assertSame('us-west-2', $createCall['LocationConstraint']);

        (new ReflectionProperty(AbstractAmazonS3::class, 'options'))->setValue($adapter, ['create' => false]);
        (new ReflectionProperty(AbstractAmazonS3::class, 'bucketExists'))->setValue($adapter, false);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The configured bucket "bucket" does not exist.');
        $adapter->ensure();
    }

    public function testAwsMimeType(): void
    {
        $service = new ServiceStub(['headObject' => new Result(['ContentType' => 'text/plain'])]);
        $adapter = $this->adapter(ExposedAwsS3::class, $service);

        $this->assertSame('text/plain', $adapter->mimeType('a.txt'));

        $service->returns['headObject'] = new Result();
        $this->assertFalse($adapter->mimeType('a.txt'));

        $service->throws[] = 'headObject';
        $this->assertFalse($adapter->mimeType('a.txt'));
    }

    public function testAwsRenameAndDelete(): void
    {
        $service = new ServiceStub(['deleteObject' => true]);
        $adapter = $this->adapter(ExposedAwsS3::class, $service);

        $this->assertTrue($adapter->rename('a.txt', 'b.txt'));
        $copyCall = $service->calls['copyObject'][0][0];
        $this->assertIsArray($copyCall);
        $this->assertSame('bucket/root/a.txt', $copyCall['CopySource']);
        $this->assertTrue($adapter->delete('a.txt'));

        $service->throws[] = 'copyObject';
        $this->assertFalse($adapter->rename('a.txt', 'b.txt'));

        $service->throws[] = 'deleteObject';
        $this->assertFalse($adapter->delete('a.txt'));
    }

    public function testAsyncRead(): void
    {
        $service = new ServiceStub([
            'getObject' => new AsyncResultStub('text/plain', new AsyncBodyStub('hello')),
        ]);
        $adapter = $this->adapter(ExposedAsyncAwsS3::class, $service);

        $this->assertSame('hello', $adapter->read('a.txt'));
        $this->assertSame('text/plain', $adapter->getMetadata('a.txt')['ContentType']);

        $service->throws[] = 'getObject';
        $this->assertFalse($adapter->read('a.txt'));
    }

    public function testAsyncWrite(): void
    {
        $service = new ServiceStub();
        $adapter = $this->adapter(ExposedAsyncAwsS3::class, $service, ['detectContentType' => true]);

        $this->assertSame(5, $adapter->write('a.txt', 'hello'));
        $call = $service->calls['upload'][0][3];
        $this->assertIsArray($call);
        $this->assertSame('text/plain', $call['ContentType']);

        $service->throws[] = 'upload';
        $this->assertFalse($adapter->write('a.txt', 'hello'));

        $plain = $this->adapter(ExposedAsyncAwsS3::class, new ServiceStub());
        $this->assertSame(5, $plain->write('a.txt', 'hello'));
    }

    public function testAsyncExists(): void
    {
        $adapter = $this->adapter(ExposedAsyncAwsS3::class, new ServiceStub(['has' => true]));

        $this->assertTrue($adapter->exists('a.txt'));
    }

    public function testAsyncMtime(): void
    {
        $service = new ServiceStub([
            'headObject' => new AsyncResultStub(lastModified: new DateTimeImmutable('2024-01-02')),
        ]);
        $adapter = $this->adapter(ExposedAsyncAwsS3::class, $service);

        $this->assertSame(1704153600, $adapter->mtime('a.txt'));

        $service->returns['headObject'] = new AsyncResultStub();
        $this->assertFalse($adapter->mtime('a.txt'));

        $service->throws[] = 'headObject';
        $this->assertFalse($adapter->mtime('a.txt'));
    }

    public function testAsyncSize(): void
    {
        $service = new ServiceStub(['headObject' => new AsyncResultStub(contentLength: 42)]);
        $adapter = $this->adapter(ExposedAsyncAwsS3::class, $service);

        $this->assertSame(42, $adapter->size('a.txt'));

        $service->returns['headObject'] = new AsyncResultStub();
        $this->assertFalse($adapter->size('a.txt'));

        $service->throws[] = 'headObject';
        $this->assertFalse($adapter->size('a.txt'));
    }

    public function testAsyncListKeysWithPrefixAndWithout(): void
    {
        $service = new ServiceStub([
            'listObjectsV2' => new AsyncResultStub(contents: [
                new AsyncResultStub(key: 'root/a.txt'),
                new AsyncResultStub(key: 123),
                new stdClass(),
            ]),
        ]);
        $adapter = $this->adapter(ExposedAsyncAwsS3::class, $service);

        $this->assertSame(['keys' => ['a.txt'], 'dirs' => []], $adapter->listKeys('pre'));
        $call0 = $service->calls['listObjectsV2'][0][0];
        $this->assertIsArray($call0);
        $this->assertSame('root/pre', $call0['Prefix']);
        $adapter->listKeys();
        $call1 = $service->calls['listObjectsV2'][1][0];
        $this->assertIsArray($call1);
        $this->assertSame('root', $call1['Prefix']);

        $emptyDirService = new ServiceStub(['listObjectsV2' => new AsyncResultStub(contents: [])]);
        $emptyDir = $this->adapter(ExposedAsyncAwsS3::class, $emptyDirService, [
            'options' => ['acl' => 'private', 'directory' => '', 'create' => true],
        ]);
        $emptyDir->listKeys();
        $call = $emptyDirService->calls['listObjectsV2'][0][0];
        $this->assertIsArray($call);
        $this->assertArrayNotHasKey('Prefix', $call);

        $badDirService = new ServiceStub(['listObjectsV2' => new AsyncResultStub(contents: [])]);
        $badDir = $this->adapter(ExposedAsyncAwsS3::class, $badDirService, [
            'options' => ['acl' => 'private', 'directory' => 123, 'create' => true],
        ]);
        $badDir->listKeys();
        $call = $badDirService->calls['listObjectsV2'][0][0];
        $this->assertIsArray($call);
        $this->assertArrayNotHasKey('Prefix', $call);
    }

    public function testAsyncIsDirectory(): void
    {
        $service = new ServiceStub(['listObjectsV2' => new AsyncResultStub(contents: [new AsyncResultStub()])]);
        $adapter = $this->adapter(ExposedAsyncAwsS3::class, $service);

        $this->assertTrue($adapter->isDirectory('dir'));
        $call = $service->calls['listObjectsV2'][0][0];
        $this->assertIsArray($call);
        $this->assertSame('root/dir/', $call['Prefix']);
    }

    public function testAsyncEnsureBucketExists(): void
    {
        $service = new ServiceStub([
            'bucketExists'     => new AsyncResultStub(success: true),
            'getConfiguration' => new AsyncConfigStub(),
        ]);
        $adapter = $this->adapter(ExposedAsyncAwsS3::class, $service);

        $this->assertTrue($adapter->ensure());
        $this->assertTrue($adapter->ensure());
        $service->returns['bucketExists'] = new AsyncResultStub(success: false);
        (new ReflectionProperty(AbstractAmazonS3::class, 'bucketExists'))->setValue($adapter, false);
        $this->assertTrue($adapter->ensure());
        $createCall = $service->calls['createBucket'][0][0];
        $this->assertIsArray($createCall);
        $config = $createCall['CreateBucketConfiguration'];
        $this->assertIsArray($config);
        $this->assertSame('us-west-2', $config['LocationConstraint']);
        $this->assertSame(Configuration::OPTION_REGION, 'region');

        (new ReflectionProperty(AbstractAmazonS3::class, 'options'))->setValue($adapter, ['create' => false]);
        (new ReflectionProperty(AbstractAmazonS3::class, 'bucketExists'))->setValue($adapter, false);
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The configured bucket "bucket" does not exist.');
        $adapter->ensure();
    }

    public function testAsyncMimeType(): void
    {
        $service = new ServiceStub(['headObject' => new AsyncResultStub('text/plain')]);
        $adapter = $this->adapter(ExposedAsyncAwsS3::class, $service);

        $this->assertSame('text/plain', $adapter->mimeType('a.txt'));

        $service->returns['headObject'] = new AsyncResultStub();
        $this->assertFalse($adapter->mimeType('a.txt'));

        $service->throws[] = 'headObject';
        $this->assertFalse($adapter->mimeType('a.txt'));
    }

    public function testAsyncRenameAndDelete(): void
    {
        $service = new ServiceStub(['deleteObject' => true]);
        $adapter = $this->adapter(ExposedAsyncAwsS3::class, $service);

        $this->assertTrue($adapter->rename('a.txt', 'b.txt'));
        $copyCall = $service->calls['copyObject'][0][0];
        $this->assertIsArray($copyCall);
        $this->assertSame('bucket/root/a.txt', $copyCall['CopySource']);
        $this->assertTrue($adapter->delete('a.txt'));

        $service->throws[] = 'copyObject';
        $this->assertFalse($adapter->rename('a.txt', 'b.txt'));

        $service->throws[] = 'deleteObject';
        $this->assertFalse($adapter->delete('a.txt'));
    }
}
