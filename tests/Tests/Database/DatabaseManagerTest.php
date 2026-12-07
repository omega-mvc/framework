<?php

declare(strict_types=1);

namespace Tests\Database;

use Omega\Database\ConnectionInterface;
use Omega\Database\DatabaseManager;
use Omega\Database\Exceptions\InvalidConfigurationException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionProperty;
use Tests\Database\ManagesDatabase;
use Tests\TestCase;

#[CoversClass(DatabaseManager::class)]
#[CoversClass(InvalidConfigurationException::class)]
final class DatabaseManagerTest extends TestCase
{
    use ManagesDatabase;

    protected function tearDown(): void
    {
        $this->dropConnection();

        parent::tearDown();
    }

    #[DataProvider('engineProvider')]
    public function testItCanSetDefaultConnection(string $engine): void
    {
        $this->createConnection($engine);
        $this->createUserSchema();

        $db = new DatabaseManager([
            'testing' => $this->env,
        ]);

        $db->setDefaultConnection($this->pdo);
        $this->assertTrue($db->query('SELECT * FROM users')->execute());
    }

    #[DataProvider('engineProvider')]
    public function testItCanGetConnection(string $engine): void
    {
        $this->createConnection($engine);
        $this->createUserSchema();

        $db = new DatabaseManager([
            'testing' => $this->env,
        ]);

        $this->assertTrue($db->connection('testing')->query('SELECT * FROM users')->execute());
    }

    public function testItCanThrowExceptionWhenConnectionNotConfigure(): void
    {
        $db = new DatabaseManager([
            'invalid' => null,
        ]);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('Database connection [invalid] not configured.');

        $this->assertTrue($db->connection('invalid')->query('SELECT * FROM users')->execute());
    }

    public function testItReturnsTheCachedConnection(): void
    {
        $connection = $this->createStub(ConnectionInterface::class);
        $manager = new DatabaseManager([]);

        self::setConnections($manager, ['cached' => $connection]);

        $this->assertSame($connection, $manager->connection('cached'));
    }

    public function testItClearsCachedConnections(): void
    {
        $manager = new DatabaseManager([]);

        self::setConnections($manager, ['default' => $this->createStub(ConnectionInterface::class)]);

        $manager->clearConnections();

        $this->assertSame([], $manager->getConnections());
    }

    public function testItReturnsItselfAsTheInstance(): void
    {
        $manager = new DatabaseManager([]);

        $this->assertSame($manager, $manager->getInstance());
    }

    public function testItDelegatesResultset(): void
    {
        $inner = $this->createMock(ConnectionInterface::class);
        $inner->expects($this->once())->method('resultset')->willReturn([['id' => 1]]);

        $this->assertSame([['id' => 1]], self::managerWith($inner)->resultset());
    }

    public function testItDelegatesSingle(): void
    {
        $inner = $this->createMock(ConnectionInterface::class);
        $inner->expects($this->once())->method('single')->willReturn(['id' => 1]);

        $this->assertSame(['id' => 1], self::managerWith($inner)->single());
    }

    public function testItDelegatesRowCount(): void
    {
        $inner = $this->createMock(ConnectionInterface::class);
        $inner->expects($this->once())->method('rowCount')->willReturn(3);

        $this->assertSame(3, self::managerWith($inner)->rowCount());
    }

    public function testItDelegatesTransaction(): void
    {
        $callback = static fn (ConnectionInterface $connection): bool => true;
        $inner = $this->createMock(ConnectionInterface::class);
        $inner->expects($this->once())->method('transaction')->with($callback)->willReturn(true);

        $this->assertTrue(self::managerWith($inner)->transaction($callback));
    }

    public function testItDelegatesBeginTransaction(): void
    {
        $inner = $this->createMock(ConnectionInterface::class);
        $inner->expects($this->once())->method('beginTransaction')->willReturn(true);

        $this->assertTrue(self::managerWith($inner)->beginTransaction());
    }

    public function testItDelegatesEndTransaction(): void
    {
        $inner = $this->createMock(ConnectionInterface::class);
        $inner->expects($this->once())->method('endTransaction')->willReturn(true);

        $this->assertTrue(self::managerWith($inner)->endTransaction());
    }

    public function testItDelegatesCancelTransaction(): void
    {
        $inner = $this->createMock(ConnectionInterface::class);
        $inner->expects($this->once())->method('cancelTransaction')->willReturn(true);

        $this->assertTrue(self::managerWith($inner)->cancelTransaction());
    }

    public function testItDelegatesInTransaction(): void
    {
        $inner = $this->createMock(ConnectionInterface::class);
        $inner->expects($this->once())->method('inTransaction')->willReturn(true);

        $this->assertTrue(self::managerWith($inner)->inTransaction());
    }

    public function testItDelegatesLastInsertId(): void
    {
        $inner = $this->createMock(ConnectionInterface::class);
        $inner->expects($this->once())->method('lastInsertId')->willReturn('42');

        $this->assertSame('42', self::managerWith($inner)->lastInsertId());
    }

    public function testItDelegatesFlushLogs(): void
    {
        $inner = $this->createMock(ConnectionInterface::class);
        $inner->expects($this->once())->method('flushLogs');

        self::managerWith($inner)->flushLogs();
    }

    public function testItDelegatesGetLogs(): void
    {
        $logs = [['query' => 'SELECT 1', 'time' => 1.5]];
        $inner = $this->createMock(ConnectionInterface::class);
        $inner->expects($this->once())->method('getLogs')->willReturn($logs);

        $this->assertSame($logs, self::managerWith($inner)->getLogs());
    }

    public function testItDelegatesBindWithoutAnExplicitType(): void
    {
        $inner = $this->createMock(ConnectionInterface::class);
        $inner->expects($this->once())->method('bind')->with('id', 10, null)->willReturnSelf();

        $manager = self::managerWith($inner);

        $this->assertSame($manager, $manager->bind('id', 10));
    }

    public function testItDelegatesBindWithAnExplicitType(): void
    {
        $inner = $this->createMock(ConnectionInterface::class);
        $inner->expects($this->once())->method('bind')->with('id', 'value', PDO::PARAM_STR)->willReturnSelf();

        $manager = self::managerWith($inner);

        $this->assertSame($manager, $manager->bind('id', 'value', PDO::PARAM_STR));
    }

    public function testItResetsConnectionsForRequest(): void
    {
        $active = $this->createMock(ConnectionInterface::class);
        $active->expects($this->once())->method('flushLogs');
        $active->expects($this->once())->method('inTransaction')->willReturn(true);
        $active->expects($this->once())->method('cancelTransaction');

        $idle = $this->createMock(ConnectionInterface::class);
        $idle->expects($this->once())->method('flushLogs');
        $idle->expects($this->once())->method('inTransaction')->willReturn(false);
        $idle->expects($this->never())->method('cancelTransaction');

        $manager = new DatabaseManager([]);

        self::setConnections($manager, ['active' => $active, 'idle' => $idle]);

        $manager->resetConnectionsForRequest();
    }

    private static function managerWith(ConnectionInterface $connection): DatabaseManager
    {
        return (new DatabaseManager([]))->setDefaultConnection($connection);
    }

    /**
     * @param array<string, ConnectionInterface> $connections
     */
    private static function setConnections(DatabaseManager $manager, array $connections): void
    {
        $property = new ReflectionProperty(DatabaseManager::class, 'connections');
        $property->setValue($manager, $connections);
    }
}
