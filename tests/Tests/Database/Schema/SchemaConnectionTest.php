<?php

declare(strict_types=1);

namespace Tests\Database\Schema;

use Omega\Database\Exceptions\InvalidConfigurationException;
use Omega\Database\Schema\SchemaConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionClass;
use RuntimeException;
use Tests\TestCase;

use function is_string;
use function realpath;

#[CoversClass(SchemaConnection::class)]
final class SchemaConnectionTest extends TestCase
{
    public function testItExposesTheConfiguredDatabaseName(): void
    {
        $connection = new SchemaConnection([
            'driver'   => 'sqlite',
            'path'     => ':memory:',
            'database' => 'omega_db',
        ]);

        $this->assertSame('omega_db', $connection->getDatabase());
    }

    public function testItFallsBackToAnEmptyDatabaseName(): void
    {
        $connection = new SchemaConnection([
            'driver' => 'sqlite',
            'path'   => ':memory:',
        ]);

        $this->assertSame('', $connection->getDatabase());
    }

    public function testItBuildsMysqlDsnWithDefaults(): void
    {
        $this->assertSame(
            'mysql:host=localhost;port=3306;charset=utf8mb4',
            self::buildDsn(['driver' => 'mysql', 'host' => 'localhost'])
        );
    }

    public function testItBuildsMysqlDsnWithCustomPortAndCharset(): void
    {
        $this->assertSame(
            'mysql:host=db.example.com;port=3307;charset=latin1',
            self::buildDsn([
                'driver'  => 'mysql',
                'host'    => 'db.example.com',
                'port'    => 3307,
                'charset' => 'latin1',
            ])
        );
    }

    public function testItBuildsMariadbDsnWithTheMysqlFormat(): void
    {
        $this->assertSame(
            'mysql:host=mariadb.example.com;port=3306;charset=utf8mb4',
            self::buildDsn(['driver' => 'mariadb', 'host' => 'mariadb.example.com'])
        );
    }

    public function testItRejectsMysqlWithoutHost(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('mysql requires host.');
        self::buildDsn(['driver' => 'mysql']);
    }

    public function testItRejectsMysqlWithAnEmptyHost(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('mysql requires host.');
        self::buildDsn(['driver' => 'mysql', 'host' => '']);
    }

    public function testItBuildsPgsqlDsnWithDefaults(): void
    {
        $this->assertSame(
            'pgsql:host=localhost;port=5432',
            self::buildDsn(['driver' => 'pgsql', 'host' => 'localhost'])
        );
    }

    public function testItBuildsPgsqlDsnWithCustomPort(): void
    {
        $this->assertSame(
            'pgsql:host=pg.server.com;port=5433',
            self::buildDsn([
                'driver' => 'pgsql',
                'host'   => 'pg.server.com',
                'port'   => 5433,
            ])
        );
    }

    public function testItRejectsPgsqlWithoutHost(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('pgsql requires host.');
        self::buildDsn(['driver' => 'pgsql']);
    }

    public function testItRejectsPgsqlWithAnEmptyHost(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('pgsql requires host.');
        self::buildDsn(['driver' => 'pgsql', 'host' => '']);
    }

    public function testItBuildsSqliteMemoryDsn(): void
    {
        $this->assertSame(
            'sqlite::memory:',
            self::buildDsn(['driver' => 'sqlite', 'path' => ':memory:'])
        );
    }

    public function testItKeepsSqliteModeMemoryQueryStrings(): void
    {
        $this->assertSame(
            'sqlite:/path/to/db.sqlite?mode=memory',
            self::buildDsn([
                'driver' => 'sqlite',
                'path'   => '/path/to/db.sqlite?mode=memory',
            ])
        );

        $this->assertSame(
            'sqlite:/path/to/db.sqlite?cache=shared&mode=memory',
            self::buildDsn([
                'driver' => 'sqlite',
                'path'   => '/path/to/db.sqlite?cache=shared&mode=memory',
            ])
        );
    }

    public function testItResolvesSqliteFilePaths(): void
    {
        $real = realpath(__FILE__);
        $this->assertNotFalse($real);

        $this->assertSame(
            'sqlite:' . $real,
            self::buildDsn(['driver' => 'sqlite', 'path' => __FILE__])
        );
    }

    public function testItRejectsSqliteWithoutPath(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('SQLite requires path.');
        self::buildDsn(['driver' => 'sqlite']);
    }

    public function testItRejectsSqliteWithAnEmptyPath(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('SQLite requires path.');
        self::buildDsn(['driver' => 'sqlite', 'path' => '']);
    }

    public function testItRejectsSqliteWithAnInvalidFilePath(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('SQLite requires valid file path.');
        self::buildDsn([
            'driver' => 'sqlite',
            'path'   => '/non/existent/path/database.sqlite',
        ]);
    }

    public function testItRejectsUnsupportedDrivers(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessageIsOrContains('Unsupported database driver [oracle].');
        self::buildDsn(['driver' => 'oracle', 'host' => 'oracle.server.com']);
    }

    /**
     * Build the schema DSN without opening a real connection.
     *
     * @param  array<string, mixed> $config
     * @return string
     */
    private static function buildDsn(array $config): string
    {
        $reflection = new ReflectionClass(SchemaConnection::class);
        $connection = $reflection->newInstanceWithoutConstructor();

        $normalize  = $reflection->getMethod('normalizeConfigs');
        $normalized = $normalize->invoke($connection, $config);

        $reflection->getProperty('configs')->setValue($connection, $normalized);

        $dsn = $reflection->getMethod('buildDsn')->invoke($connection);

        if (!is_string($dsn)) {
            throw new RuntimeException('buildDsn() must return a string DSN.');
        }

        return $dsn;
    }
}
