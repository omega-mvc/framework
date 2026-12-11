<?php

declare(strict_types=1);

namespace Tests\Database\Seeder;

use LogicException;
use Omega\Database\ConnectionInterface;
use Omega\Database\Query\Insert;
use Omega\Database\Query\Query;
use Omega\Database\Seeder\AbstractSeeder;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;
use Tests\Database\Seeder\Fixtures\RecordingSeeder;
use Tests\TestCase;

#[CoversClass(AbstractSeeder::class)]
final class AbstractSeederTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        RecordingSeeder::$connection = null;
        RecordingSeeder::$runs       = 0;
    }

    public function testItStoresTheInjectedConnection(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);

        $seeder = new RecordingSeeder($connection);

        $this->assertSame($connection, $seeder->connection());
    }

    public function testItCallsAnotherSeederWithTheSameConnection(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $seeder     = new RecordingSeeder($connection);

        $seeder->call(RecordingSeeder::class);

        $this->assertSame(1, RecordingSeeder::$runs);
        $this->assertSame($connection, RecordingSeeder::$connection);
    }

    public function testItThrowsWhenTheCalledClassIsNotASeeder(): void
    {
        $seeder = new RecordingSeeder($this->createStub(ConnectionInterface::class));

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Seeder [Omega\Database\Query\Query] must implement SeederInterface.');

        $seeder->call(Query::class);
    }

    public function testItCreatesAnInsertForTheGivenTable(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $seeder     = new RecordingSeeder($connection);

        $insert = $seeder->create('users');

        $table = new ReflectionProperty(Insert::class, 'table');
        $pdo   = new ReflectionProperty(Insert::class, 'pdo');

        $this->assertInstanceOf(Insert::class, $insert);
        $this->assertSame('users', $table->getValue($insert));
        $this->assertSame($connection, $pdo->getValue($insert));
    }
}
