<?php

declare(strict_types=1);

namespace Tests\Database;

use Omega\Application\Application;
use Omega\Config\ConfigRepository;
use Omega\Database\ConnectionInterface;
use Omega\Database\DatabaseManager;
use Omega\Database\DatabaseServiceProvider;
use Omega\Database\Exceptions\InvalidConfigurationException;
use Omega\Database\Query\Query;
use Omega\Database\Schema\Schema;
use Omega\Database\Schema\SchemaConnection;
use Omega\Database\SqliteConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

use function sys_get_temp_dir;
use function tempnam;
use function unlink;

#[CoversClass(DatabaseServiceProvider::class)]
#[CoversClass(InvalidConfigurationException::class)]
final class DatabaseServiceProviderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app = new Application('/');
    }

    public function testBootsTheDatabaseBindings(): void
    {
        $dsn = ['driver' => 'sqlite', 'database' => 'omega_test', 'path' => ':memory:'];

        $this->bootSqlite($dsn);

        $this->assertSame('sqlite', $this->app->get('dsn.default'));
        $this->assertSame(['sqlite' => $dsn], $this->app->get('dsn.connections'));
        $this->assertSame($dsn, $this->app->get('dsn.sql'));

        $database = $this->app->get('database');
        $this->assertInstanceOf(SqliteConnection::class, $database);
        $this->assertSame($database, $this->app->get(ConnectionInterface::class));

        $this->assertInstanceOf(SchemaConnection::class, $this->app->get(SchemaConnection::class));
        $this->assertInstanceOf(Query::class, $this->app->get('Query'));

        $schema = $this->app->get('Schema');
        $this->assertInstanceOf(Schema::class, $schema);
        $this->assertStringContainsString(
            'CREATE TABLE omega_test.users',
            (string) $schema->create()->table('users')
        );

        $this->assertInstanceOf(DatabaseManager::class, $this->app->get(DatabaseManager::class));
    }

    public function testResolvesTheDatabaseNameFromTheDatabaseNameKey(): void
    {
        $dsn = ['driver' => 'sqlite', 'path' => ':memory:', 'database_name' => 'omega_named'];

        $this->bootSqlite($dsn);

        $schema = $this->app->get('Schema');
        $this->assertInstanceOf(Schema::class, $schema);
        $this->assertStringContainsString(
            'CREATE TABLE omega_named.users',
            (string) $schema->create()->table('users')
        );
    }

    public function testResolvesTheDatabaseNameFromTheSqlitePath(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'omega_db_provider_');

        if ($path === false) {
            $this->markTestSkipped('Unable to allocate a temporary SQLite file.');
        }

        try {
            $this->bootSqlite(['driver' => 'sqlite', 'path' => $path]);

            $schema = $this->app->get('Schema');
            $this->assertInstanceOf(Schema::class, $schema);
            $this->assertStringContainsString(
                'CREATE TABLE ' . $path . '.users',
                (string) $schema->create()->table('users')
            );
        } finally {
            @unlink($path);
        }
    }

    public function testFallsBackToThePathWhenTheDatabaseValueIsNotAString(): void
    {
        $this->bootSqlite(['driver' => 'sqlite', 'database' => 123, 'path' => ':memory:']);

        $schema = $this->app->get('Schema');
        $this->assertInstanceOf(Schema::class, $schema);
        $this->assertStringContainsString(
            'CREATE TABLE :memory:.users',
            (string) $schema->create()->table('users')
        );
    }

    public function testResolvesAnEmptyDatabaseNameWhenNoNameIsConfigured(): void
    {
        $this->bootSqlite(['driver' => 'sqlite']);

        $this->assertSame(['driver' => 'sqlite'], $this->app->get('dsn.sql'));
    }

    public function testRejectsAConfigServiceThatIsNotAConfigRepository(): void
    {
        $this->app->set('config', []);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Database configuration not found in the application config.');

        (new DatabaseServiceProvider($this->app))->boot();
    }

    public function testRejectsAMissingDefaultConnection(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Database connection [unknown] not configured.');

        $this->bootProvider([
            'db' => [
                'connections' => [
                    'sqlite' => ['driver' => 'sqlite'],
                ],
            ],
        ]);
    }

    public function testRejectsANonStringDefaultConnection(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Database connection [unknown] not configured.');

        $this->bootProvider([
            'db' => [
                'default' => 123,
                'connections' => [
                    'sqlite' => ['driver' => 'sqlite'],
                ],
            ],
        ]);
    }

    public function testRejectsNonArrayConnections(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Database connection [sqlite] not configured.');

        $this->bootProvider([
            'db' => [
                'default' => 'sqlite',
                'connections' => 'not-an-array',
            ],
        ]);
    }

    public function testRejectsAnUnknownDefaultConnection(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Database connection [sqlite] not configured.');

        $this->bootProvider([
            'db' => [
                'default' => 'sqlite',
                'connections' => [
                    'mysql' => ['driver' => 'mysql'],
                ],
            ],
        ]);
    }

    public function testRejectsADefaultConnectionThatIsNotAnArray(): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Database connection [sqlite] is not an array.');

        $this->bootProvider([
            'db' => [
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => 'not-an-array',
                ],
            ],
        ]);
    }

    public function testSkipsInvalidConnectionEntriesWhileNormalizing(): void
    {
        $this->bootProvider([
            'db' => [
                'default' => 'sqlite',
                'connections' => [
                    'sqlite' => [
                        'driver' => 'sqlite',
                        'database' => 'omega',
                        'path' => ':memory:',
                        0 => 'ignored',
                    ],
                    0 => ['driver' => 'sqlite'],
                    'empty' => [],
                    'broken' => 'not-an-array',
                ],
            ],
        ]);

        $this->assertSame(
            [
                'sqlite' => ['driver' => 'sqlite', 'database' => 'omega', 'path' => ':memory:'],
                'empty' => [],
            ],
            $this->app->get('dsn.connections')
        );
    }

    public function testDatabaseFactoryRejectsAnUnsupportedDriver(): void
    {
        $this->bootSqlite(['driver' => 'oracle']);

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Unsupported database driver [oracle].');

        $this->app->get('database');
    }

    public function testQueryFactoryRejectsANonConnectionDatabaseService(): void
    {
        $this->bootSqlite(['driver' => 'sqlite', 'database' => 'omega', 'path' => ':memory:']);
        $this->app->set('database', 'not-a-connection');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Database service [database] is not a ConnectionInterface.');

        $this->app->get('Query');
    }

    public function testSchemaFactoryRejectsANonSchemaConnectionService(): void
    {
        $this->bootSqlite(['driver' => 'sqlite', 'database' => 'omega', 'path' => ':memory:']);
        $this->app->set(SchemaConnection::class, 'not-a-schema-connection');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage(
            'Database service [Omega\Database\Schema\SchemaConnection] is not a SchemaConnectionInterface.'
        );

        $this->app->get('Schema');
    }

    public function testDatabaseManagerFactoryRejectsANonConnectionDatabaseService(): void
    {
        $this->bootSqlite(['driver' => 'sqlite', 'database' => 'omega', 'path' => ':memory:']);
        $this->app->set('database', 'not-a-connection');

        $this->expectException(InvalidConfigurationException::class);
        $this->expectExceptionMessage('Database service [database] is not a ConnectionInterface.');

        $this->app->get(DatabaseManager::class);
    }

    /**
     * Boot the provider with a single SQLite connection.
     *
     * @param array<string, mixed> $dsn SQLite connection configuration.
     */
    private function bootSqlite(array $dsn): void
    {
        $this->bootProvider([
            'db' => [
                'default'     => 'sqlite',
                'connections' => ['sqlite' => $dsn],
            ],
        ]);
    }

    /**
     * Boot the provider with the given application configuration.
     *
     * @param array<string, mixed> $config Application configuration.
     */
    private function bootProvider(array $config): void
    {
        $this->app->set('config', static fn (): ConfigRepository => new ConfigRepository($config));

        (new DatabaseServiceProvider($this->app))->boot();
    }
}
