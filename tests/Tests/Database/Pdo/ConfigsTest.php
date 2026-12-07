<?php

declare(strict_types=1);

namespace Tests\Database\Pdo;

use Omega\Database\ConnectionFactory;
use Omega\Database\Exceptions\InvalidConfigurationException;
use Omega\Database\MariadbConnection;
use Omega\Database\MysqlConnection;
use Omega\Database\PgsqlConnection;
use Omega\Database\SqliteConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionClass;
use RuntimeException;
use Tests\TestCase;

use function is_string;

#[CoversClass(MysqlConnection::class)]
#[CoversClass(MariadbConnection::class)]
#[CoversClass(PgsqlConnection::class)]
#[CoversClass(SqliteConnection::class)]
#[CoversClass(ConnectionFactory::class)]
#[CoversClass(InvalidConfigurationException::class)]
final class ConfigsTest extends TestCase
{
    public function testItNormalizesLegacyConfigKeys(): void
    {
        $reflection = new ReflectionClass(MysqlConnection::class);
        $connection = $reflection->newInstanceWithoutConstructor();

        $normalize = $reflection->getMethod('normalizeConfigs');

        $configs = $normalize->invoke($connection, [
            'driver'        => 'mysql',
            'host'          => 'localhost',
            'database_name' => 'db_from_name',
            'user'          => 'legacy_user',
            'options'       => [\PDO::ATTR_PERSISTENT => false],
        ]);

        $this->assertIsArray($configs);
        $this->assertSame('mysql', $configs['driver']);
        $this->assertSame('db_from_name', $configs['database']);
        $this->assertSame('legacy_user', $configs['username']);
        $this->assertSame([\PDO::ATTR_PERSISTENT => false], $configs['options']);
    }

    public function testItCanCreateMysqlDsnWithAllParameters(): void
    {
        $config = [
            'driver'   => 'mysql',
            'host'     => '127.0.0.1',
            'database' => 'test_db',
            'port'     => 3306,
            'charset'  => 'utf8mb4',
        ];

        $this->assertEquals(
            'mysql:host=127.0.0.1;port=3306;dbname=test_db;charset=utf8mb4',
            self::buildDsn(MysqlConnection::class, $config)
        );
    }

    public function testItCanCreateMysqlDsnWithMinimalParameters(): void
    {
        $config = [
            'driver'   => 'mysql',
            'host'     => 'localhost',
            'database' => 'test_db',
        ];

        $this->assertEquals(
            'mysql:host=localhost;port=3306;dbname=test_db;charset=utf8mb4',
            self::buildDsn(MysqlConnection::class, $config)
        );
    }

    public function testItCanCreateMysqlDsnWithCustomPort(): void
    {
        $config = [
            'driver'   => 'mysql',
            'host'     => '192.168.1.100',
            'database' => 'custom_db',
            'port'     => 3307,
        ];

        $this->assertEquals(
            'mysql:host=192.168.1.100;port=3307;dbname=custom_db;charset=utf8mb4',
            self::buildDsn(MysqlConnection::class, $config)
        );
    }

    public function testItCanCreateMysqlDsnWithCustomCharset(): void
    {
        $config = [
            'driver'   => 'mysql',
            'host'     => 'db.example.com',
            'database' => 'legacy_db',
            'charset'  => 'latin1',
        ];

        $this->assertEquals(
            'mysql:host=db.example.com;port=3306;dbname=legacy_db;charset=latin1',
            self::buildDsn(MysqlConnection::class, $config)
        );
    }

    public function testItCanCreateMysqlDsnWithZeroPort(): void
    {
        $config = [
            'driver'   => 'mysql',
            'host'     => 'localhost',
            'database' => 'test_db',
            'port'     => 0,
        ];

        $this->assertEquals(
            'mysql:host=localhost;port=0;dbname=test_db;charset=utf8mb4',
            self::buildDsn(MysqlConnection::class, $config)
        );
    }

    public function testItCanCreateMysqlDsnThrowsExceptionWhenHostMissing(): void
    {
        $config = [
            'driver'   => 'mysql',
            'database' => 'test_db',
        ];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('MySQL requires host and database.');
        self::buildDsn(MysqlConnection::class, $config);
    }

    public function testItCanCreateMysqlDsnThrowsExceptionWhenDatabaseMissing(): void
    {
        $config = [
            'driver' => 'mysql',
            'host'   => 'localhost',
        ];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('MySQL requires host and database.');
        self::buildDsn(MysqlConnection::class, $config);
    }

    // MariaDB Driver Tests (shares same logic as MySQL)

    public function testItCanCreateMariadbDsnWithAllParameters(): void
    {
        $config = [
            'driver'   => 'mariadb',
            'host'     => 'mariadb.example.com',
            'database' => 'maria_db',
            'port'     => 3306,
            'charset'  => 'utf8',
        ];

        $this->assertEquals(
            'mysql:host=mariadb.example.com;port=3306;dbname=maria_db;charset=utf8',
            self::buildDsn(MariadbConnection::class, $config)
        );
    }

    public function testItCanCreateMariadbDsnThrowsExceptionWhenHostMissing(): void
    {
        $config = [
            'driver'   => 'mariadb',
            'database' => 'test_db',
        ];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('MariaDB requires host and database.');
        self::buildDsn(MariadbConnection::class, $config);
    }

    // PostgreSQL Driver Tests

    public function testItCanCreatePgsqlDsnWithAllParameters(): void
    {
        $config = [
            'driver'   => 'pgsql',
            'host'     => 'localhost',
            'database' => 'postgres_db',
            'port'     => 5432,
            'charset'  => 'utf8',
        ];

        $this->assertEquals(
            "pgsql:host=localhost;port=5432;dbname=postgres_db;options='--client_encoding=utf8'",
            self::buildDsn(PgsqlConnection::class, $config)
        );
    }

    public function testItCanCreatePgsqlDsnWithMinimalParameters(): void
    {
        $config = [
            'driver'   => 'pgsql',
            'host'     => '127.0.0.1',
            'database' => 'test_db',
        ];

        $this->assertEquals(
            "pgsql:host=127.0.0.1;port=5432;dbname=test_db;options='--client_encoding=utf8'",
            self::buildDsn(PgsqlConnection::class, $config)
        );
    }

    public function testItCanCreatePgsqlDsnWithCustomPort(): void
    {
        $config = [
            'driver'   => 'pgsql',
            'host'     => 'pg.server.com',
            'database' => 'production_db',
            'port'     => 5433,
        ];

        $this->assertEquals(
            "pgsql:host=pg.server.com;port=5433;dbname=production_db;options='--client_encoding=utf8'",
            self::buildDsn(PgsqlConnection::class, $config)
        );
    }

    public function testItCanCreatePgsqlDsnWithCustomEncoding(): void
    {
        $config = [
            'driver'   => 'pgsql',
            'host'     => 'postgres.example.com',
            'database' => 'international_db',
            'charset'  => 'latin1',
        ];

        $this->assertEquals(
            "pgsql:host=postgres.example.com;port=5432;dbname=international_db;options='--client_encoding=latin1'",
            self::buildDsn(PgsqlConnection::class, $config)
        );
    }

    public function testItCanCreatePgsqlDsnWithZeroPort(): void
    {
        $config = [
            'driver'   => 'pgsql',
            'host'     => 'localhost',
            'database' => 'test_db',
            'port'     => 0,
        ];

        $this->assertEquals(
            "pgsql:host=localhost;port=0;dbname=test_db;options='--client_encoding=utf8'",
            self::buildDsn(PgsqlConnection::class, $config)
        );
    }

    public function testItCanCreatePgsqlDsnThrowsExceptionWhenHostMissing(): void
    {
        $config = [
            'driver'   => 'pgsql',
            'database' => 'test_db',
            'port'     => 5432,
        ];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('PostgreSQL requires host and database.');
        self::buildDsn(PgsqlConnection::class, $config);
    }

    public function testItCanCreatePgsqlDsnThrowsExceptionWhenDatabaseMissing(): void
    {
        $config = [
            'driver' => 'pgsql',
            'host'   => 'localhost',
            'port'   => 5432,
        ];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('PostgreSQL requires host and database.');
        self::buildDsn(PgsqlConnection::class, $config);
    }

    // SQLite Driver Tests

    public function testItCanCreateSqliteDsnWithMemoryDatabase(): void
    {
        $config = [
            'driver'   => 'sqlite',
            'database' => ':memory:',
        ];

        $this->assertEquals(
            'sqlite::memory:',
            self::buildDsn(SqliteConnection::class, $config)
        );
    }

    public function testItCanCreateSqliteDsnWithModeMemoryQueryParameter(): void
    {
        $config = [
            'driver'   => 'sqlite',
            'database' => '/path/to/db.sqlite?mode=memory',
        ];

        $this->assertEquals(
            'sqlite:/path/to/db.sqlite?mode=memory',
            self::buildDsn(SqliteConnection::class, $config)
        );
    }

    public function testItCanCreateSqliteDsnWithCacheSharedAndModeMemoryQueryParameter(): void
    {
        $config = [
            'driver'   => 'sqlite',
            'database' => '/path/to/db.sqlite?cache=shared&mode=memory',
        ];

        $this->assertEquals(
            'sqlite:/path/to/db.sqlite?cache=shared&mode=memory',
            self::buildDsn(SqliteConnection::class, $config)
        );
    }

    public function testItCanCreateSqliteDsnThrowsExceptionWhenDatabaseMissing(): void
    {
        $config = [
            'driver' => 'sqlite',
            'host'   => 'localhost',
        ];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('SQLite requires path.');
        self::buildDsn(SqliteConnection::class, $config);
    }

    public function testItCanCreateSqliteDsnThrowsExceptionForInvalidPath(): void
    {
        $config = [
            'driver'   => 'sqlite',
            'database' => '/non/existent/path/database.sqlite',
        ];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('SQLite requires valid file path.');
        self::buildDsn(SqliteConnection::class, $config);
    }

    // Edge Cases and Additional Coverage

    public function testItCannotCreateConnectionWithUnsupportedDriver(): void
    {
        $config = [
            'driver' => 'oracle',
            'host'   => 'oracle.server.com',
        ];

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('Unsupported database driver [oracle].');
        ConnectionFactory::make($config);
    }

    public function testItCreatesAConnectionForASupportedDriver(): void
    {
        $config = [
            'driver'   => 'sqlite',
            'database' => ':memory:',
        ];

        $connection = ConnectionFactory::make($config);

        $this->assertInstanceOf(SqliteConnection::class, $connection);
    }

    public function testItCannotCreateConnectionWithoutADriver(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('Unsupported database driver [null].');
        ConnectionFactory::make([]);
    }

    /**
     * Build the DSN for a driver class without opening a real connection.
     *
     * Driver connections connect eagerly in their constructor, so the
     * protected `buildDsn()` implementation is exercised via reflection on
     * an instance created without invoking the constructor.
     *
     * @param  class-string          $connectionClass
     * @param  array<string, mixed>  $config
     *
     * @return string
     */
    private static function buildDsn(string $connectionClass, array $config): string
    {
        $reflection = new ReflectionClass($connectionClass);
        $connection = $reflection->newInstanceWithoutConstructor();

        $normalize  = $reflection->getMethod('normalizeConfigs');
        $normalized = $normalize->invoke($connection, $config);

        $configs = $reflection->getProperty('configs');
        $configs->setValue($connection, $normalized);

        $buildDsn = $reflection->getMethod('buildDsn');

        $dsn = $buildDsn->invoke($connection);

        if (!is_string($dsn)) {
            throw new RuntimeException('buildDsn() must return a string DSN.');
        }

        return $dsn;
    }
}
