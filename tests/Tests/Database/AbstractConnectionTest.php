<?php

declare(strict_types=1);

namespace Tests\Database;

use Omega\Database\AbstractConnection;
use Omega\Database\SqliteConnection;
use PDO;
use PDOException;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;
use Tests\TestCase;
use Throwable;

use function array_replace;
use function is_array;

#[CoversClass(AbstractConnection::class)]
#[CoversClass(SqliteConnection::class)]
final class AbstractConnectionTest extends TestCase
{
    public function testItExposesTheUnderlyingPdoInstance(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);

        $this->assertInstanceOf(PDO::class, $connection->pdo());
    }

    public function testItReturnsItselfAsTheInstance(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);

        $this->assertSame($connection, $connection->getInstance());
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $expected
     */
    #[DataProvider('normalizeConfigsProvider')]
    public function testItNormalizesConfigs(array $config, array $expected): void
    {
        $this->assertSame($expected, self::normalize($config));
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function normalizeConfigsProvider(): array
    {
        return [
            'empty configuration' => [
                [],
                self::expected(),
            ],
            'modern keys with all values' => [
                [
                    'driver'   => 'pgsql',
                    'host'     => 'db.local',
                    'database' => 'app',
                    'port'     => 5432,
                    'charset'  => 'utf8',
                    'username' => 'app_user',
                    'password' => 'secret',
                    'path'     => '/tmp/app.sqlite',
                    'options'  => [
                        PDO::ATTR_PERSISTENT => true,
                        PDO::ATTR_ERRMODE    => PDO::ERRMODE_EXCEPTION,
                    ],
                ],
                self::expected([
                    'driver'   => 'pgsql',
                    'host'     => 'db.local',
                    'database' => 'app',
                    'port'     => 5432,
                    'charset'  => 'utf8',
                    'username' => 'app_user',
                    'password' => 'secret',
                    'path'     => '/tmp/app.sqlite',
                    'options'  => [
                        PDO::ATTR_PERSISTENT => true,
                        PDO::ATTR_ERRMODE    => PDO::ERRMODE_EXCEPTION,
                    ],
                ]),
            ],
            'legacy database_name and user keys' => [
                ['driver' => 'mysql', 'database_name' => 'legacy_db', 'user' => 'legacy_user'],
                self::expected(['driver' => 'mysql', 'database' => 'legacy_db', 'username' => 'legacy_user']),
            ],
            'database_name and user keys win over modern keys' => [
                [
                    'database_name' => 'from_name',
                    'database'      => 'from_database',
                    'user'          => 'from_user',
                    'username'      => 'from_username',
                ],
                self::expected(['database' => 'from_name', 'username' => 'from_user']),
            ],
            'null database_name falls back to database' => [
                ['database_name' => null, 'database' => 'fallback_db'],
                self::expected(['database' => 'fallback_db']),
            ],
            'null user falls back to username' => [
                ['user' => null, 'username' => 'fallback_user'],
                self::expected(['username' => 'fallback_user']),
            ],
            'non-string scalar values fall back to defaults' => [
                [
                    'driver'        => 123,
                    'host'          => true,
                    'database_name' => 11,
                    'database'      => 10,
                    'port'          => '3306',
                    'charset'       => [],
                    'user'          => false,
                    'username'      => 1,
                    'password'      => null,
                    'path'          => 1.5,
                ],
                self::expected(),
            ],
            'driver only' => [
                ['driver' => 'sqlite'],
                self::expected(['driver' => 'sqlite']),
            ],
            'host only' => [
                ['host' => 'localhost'],
                self::expected(['host' => 'localhost']),
            ],
            'database only' => [
                ['database' => 'app_db'],
                self::expected(['database' => 'app_db']),
            ],
            'database_name only' => [
                ['database_name' => 'legacy_db'],
                self::expected(['database' => 'legacy_db']),
            ],
            'port only' => [
                ['port' => 3307],
                self::expected(['port' => 3307]),
            ],
            'zero port is kept' => [
                ['port' => 0],
                self::expected(['port' => 0]),
            ],
            'charset only' => [
                ['charset' => 'latin1'],
                self::expected(['charset' => 'latin1']),
            ],
            'username only' => [
                ['username' => 'app_user'],
                self::expected(['username' => 'app_user']),
            ],
            'user only' => [
                ['user' => 'legacy_user'],
                self::expected(['username' => 'legacy_user']),
            ],
            'password only' => [
                ['password' => 'secret'],
                self::expected(['password' => 'secret']),
            ],
            'path only' => [
                ['path' => '/tmp/app.sqlite'],
                self::expected(['path' => '/tmp/app.sqlite']),
            ],
            'non-array options are dropped' => [
                ['options' => 'not-an-array'],
                self::expected(),
            ],
            'options with a single named key are dropped' => [
                ['options' => ['named' => 1]],
                self::expected(),
            ],
            'options with a single invalid value are dropped' => [
                ['options' => [0 => 1.5]],
                self::expected(),
            ],
            'options with a single valid int are kept' => [
                ['options' => [0 => 1]],
                self::expected(['options' => [0 => 1]]),
            ],
            'options keep a valid value before a named key' => [
                ['options' => [0 => 1, 'named' => 1]],
                self::expected(['options' => [0 => 1]]),
            ],
            'options keep a valid value after a named key' => [
                ['options' => ['named' => 1, 0 => 1]],
                self::expected(['options' => [0 => 1]]),
            ],
            'options keep only int keys with scalar values' => [
                [
                    'options' => [
                        0       => 1,
                        1       => true,
                        2       => 'text',
                        3       => 1.5,
                        4       => null,
                        5       => ['nested'],
                        'named' => 1,
                    ],
                ],
                self::expected(['options' => [0 => 1, 1 => true, 2 => 'text']]),
            ],
        ];
    }

    public function testItCreatesPdoWithCredentials(): void
    {
        $pdo = self::createPdo('sqlite::memory:', 'app_user', 'secret', []);

        $statement = $pdo->query('SELECT 1');

        $this->assertInstanceOf(PDOStatement::class, $statement);
        $statement->closeCursor();
    }

    public function testItCreatesPdoWithoutCredentials(): void
    {
        $pdo = self::createPdo('sqlite::memory:', null, null, [PDO::ATTR_TIMEOUT => 1]);

        $this->assertInstanceOf(PDO::class, $pdo);
    }

    public function testItRethrowsNonLostConnectionErrors(): void
    {
        $this->expectException(PDOException::class);

        self::createPdo('sqlite:/this/path/does/not/exist/database.sqlite', null, null, []);
    }

    public function testItRetriesOnceOnLostConnection(): void
    {
        $this->expectException(PDOException::class);

        self::createPdo(
            'mysql:host=127.0.0.1;port=1;dbname=test;charset=utf8mb4',
            null,
            null,
            [PDO::ATTR_TIMEOUT => 1]
        );
    }

    public function testItKeepsThePdoWhenTheConnectionIsHealthy(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $pdo        = $connection->pdo();

        self::reconnect($connection);

        $this->assertSame($pdo, $connection->pdo());
    }

    public function testItKeepsThePdoWhenThePingReturnsNoStatement(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $pdo = new class extends PDO {
            public function __construct()
            {
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                return false;
            }
        };

        self::setPdo($connection, $pdo);

        self::reconnect($connection);

        $this->assertSame($pdo, $connection->pdo());
    }

    public function testItRethrowsNonLostConnectionErrorsWhilePinging(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $pdo = new class (new RuntimeException('boom')) extends PDO {
            public function __construct(private readonly Throwable $error)
            {
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                throw $this->error;
            }
        };

        self::setPdo($connection, $pdo);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIsOrContains('boom');

        self::reconnect($connection);
    }

    public function testItRebuildsThePdoWhenTheConnectionWasLost(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $lostPdo = new class (new PDOException('server has gone away')) extends PDO {
            public function __construct(private readonly Throwable $error)
            {
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                throw $this->error;
            }
        };

        self::setPdo($connection, $lostPdo);

        self::reconnect($connection);

        $this->assertNotSame($lostPdo, $connection->pdo());

        $statement = $connection->pdo()->query('SELECT 1');

        $this->assertInstanceOf(PDOStatement::class, $statement);
        $statement->closeCursor();
    }

    public function testItBindsValuesUsingInferredTypes(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);

        $bound = $connection
            ->query('SELECT ?, ?, ?, ?')
            ->bind(1, 1)
            ->bind(2, true)
            ->bind(3, null)
            ->bind(4, 'text');

        $this->assertSame($connection, $bound);
    }

    public function testItBindsAValueWithAnExplicitType(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);

        $bound = $connection->query('SELECT ? AS value')->bind(1, 'explicit', PDO::PARAM_STR);

        $this->assertSame($connection, $bound);
        $this->assertSame([['value' => 'explicit']], $bound->resultset());
    }

    public function testItReturnsAllRowsNormalized(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);

        $rows = $connection->query("SELECT 'alpha' AS name, 'seven' AS amount")->resultset();

        $this->assertSame([['name' => 'alpha', 'amount' => 'seven']], $rows);
    }

    public function testItReturnsAnEmptyArrayWhenThereAreNoRows(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $connection->query('SELECT 1');
        self::setStatement($connection, self::statementWithRows([]));

        $this->assertSame([], $connection->resultset());
    }

    public function testItNormalizesNonArrayRowsToEmptyArrays(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $connection->query('SELECT 1');
        self::setStatement($connection, self::statementWithRows([false, ['name' => 'alpha']]));

        $this->assertSame([[], ['name' => 'alpha']], $connection->resultset());
    }

    public function testItDropsNonStringColumnKeys(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $connection->query('SELECT 1');
        self::setStatement($connection, self::statementWithRows([[0 => 'zero', 'name' => 'alpha']]));

        $this->assertSame([['name' => 'alpha']], $connection->resultset());
    }

    public function testItKeepsRowsWithoutColumns(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $connection->query('SELECT 1');
        self::setStatement($connection, self::statementWithRows([[]]));

        $this->assertSame([[]], $connection->resultset());
    }

    public function testItReturnsASingleNormalizedRow(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);

        $this->assertSame(['value' => 'alpha'], $connection->query("SELECT 'alpha' AS value")->single());
    }

    public function testItReturnsFalseWhenSingleFindsNoRow(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);

        $this->assertFalse($connection->query('SELECT 1 AS value WHERE 0')->single());
    }

    public function testItReturnsTheLastInsertId(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $connection->pdo()->exec('CREATE TABLE items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT)');
        $connection->pdo()->exec("INSERT INTO items (name) VALUES ('alpha')");

        $this->assertSame('1', $connection->lastInsertId());
    }

    public function testItReportsWhetherATransactionIsActive(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);

        $this->assertFalse($connection->inTransaction());

        $this->assertTrue($connection->beginTransaction());
        $this->assertTrue($connection->inTransaction());

        $this->assertTrue($connection->cancelTransaction());
        $this->assertFalse($connection->inTransaction());
    }

    public function testItReturnsFalseWhenTheTransactionCannotStart(): void
    {
        $connection = new SqliteConnection(['driver' => 'sqlite', 'database' => ':memory:']);
        $pdo = new class extends PDO {
            public function __construct()
            {
            }

            public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
            {
                return false;
            }

            public function beginTransaction(): bool
            {
                return false;
            }
        };

        self::setPdo($connection, $pdo);

        $this->assertFalse($connection->transaction(static fn (): bool => true));
    }

    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    private static function normalize(array $config): array
    {
        $method = new ReflectionMethod(AbstractConnection::class, 'normalizeConfigs');
        $result = $method->invoke(self::connection(), $config);

        if (!is_array($result)) {
            throw new RuntimeException('normalizeConfigs() must return an array.');
        }

        /** @var array<string, mixed> $result */
        return $result;
    }

    /**
     * @param array<int, string|int|bool> $options
     */
    private static function createPdo(string $dsn, ?string $username, ?string $password, array $options): PDO
    {
        $method = new ReflectionMethod(AbstractConnection::class, 'createPdo');
        $pdo    = $method->invoke(self::connection(), $dsn, $username, $password, $options);

        if (!$pdo instanceof PDO) {
            throw new RuntimeException('createPdo() must return a PDO instance.');
        }

        return $pdo;
    }

    private static function reconnect(AbstractConnection $connection): void
    {
        $method = new ReflectionMethod(AbstractConnection::class, 'reconnectIfLost');
        $method->invoke($connection);
    }

    private static function setPdo(AbstractConnection $connection, PDO $pdo): void
    {
        $property = new ReflectionProperty(AbstractConnection::class, 'pdo');
        $property->setValue($connection, $pdo);
    }

    private static function setStatement(AbstractConnection $connection, PDOStatement $statement): void
    {
        $property = new ReflectionProperty(AbstractConnection::class, 'statement');
        $property->setValue($connection, $statement);
    }

    /**
     * @param array<int, mixed> $rows
     */
    private static function statementWithRows(array $rows, mixed $row = false, bool $executeResult = true): PDOStatement
    {
        return new class ($rows, $row, $executeResult) extends PDOStatement {
            /**
             * @param array<int, mixed> $rows
             */
            public function __construct(
                private readonly array $rows,
                private readonly mixed $row,
                private readonly bool $executeResult
            ) {
            }

            /**
             * @param array<int|string, mixed>|null $params
             */
            public function execute(?array $params = null): bool
            {
                return $this->executeResult;
            }

            public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
            {
                return $this->rows;
            }

            public function fetch(
                int $mode = PDO::FETCH_DEFAULT,
                int $cursorOrientation = PDO::FETCH_ORI_NEXT,
                int $cursorOffset = 0
            ): mixed {
                return $this->row;
            }
        };
    }

    private static function connection(): AbstractConnection
    {
        return new class extends AbstractConnection {
            public function __construct()
            {
            }

            protected function buildDsn(): string
            {
                return 'sqlite::memory:';
            }
        };
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function expected(array $overrides = []): array
    {
        return array_replace([
            'driver'   => 'mysql',
            'host'     => null,
            'database' => null,
            'port'     => null,
            'charset'  => null,
            'username' => null,
            'password' => null,
            'path'     => null,
            'options'  => [],
        ], $overrides);
    }
}
