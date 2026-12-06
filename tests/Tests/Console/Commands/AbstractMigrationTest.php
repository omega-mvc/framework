<?php

declare(strict_types=1);

namespace Tests\Console\Commands;

use Omega\Application\Application;
use Omega\Collection\Collection;
use Omega\Console\Commands\AbstractMigration;
use Omega\Console\Style;
use Omega\Database\Schema\SchemaConnection;
use Omega\Facade\AbstractFacade;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionMethod;
use ReflectionObject;
use Symfony\Component\Console\Application as ConsoleApplication;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Terminal;
use Symfony\Component\Console\Tester\CommandTester;
use Tests\Console\Commands\Fixtures\AbstractMigrationHarness;
use Tests\Console\Commands\Fixtures\RecordingSeedCommand;
use Tests\Console\Commands\Fixtures\ScriptedConnection;
use Tests\Console\Commands\Fixtures\ScriptedMigrationConnection;
use Tests\Console\Commands\Fixtures\ScriptedMigrationQuery;
use Tests\Console\Commands\Fixtures\ScriptedSchemaConnection;
use Tests\TestCase;

#[CoversClass(AbstractMigration::class)]
final class AbstractMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        ScriptedMigrationQuery::reset();
        ScriptedConnection::resetShared();

        (new \ReflectionProperty(AbstractMigration::class, 'vendorPaths'))->setValue(null, []);
    }

    public function testReturnsTheDatabaseNameFromTheOptionOrTheConnection(): void
    {
        $app = $this->newApp();

        [$command] = $this->makeCommand($app, ['--database' => 'from-option']);
        $this->assertSame('from-option', $this->callMethod($command, 'getDatabaseName'));

        $app->set(SchemaConnection::class, new ScriptedSchemaConnection('from-connection'));
        [$fallback] = $this->makeCommand($app);
        $this->assertSame('from-connection', $this->callMethod($fallback, 'getDatabaseName'));

        $app->flush();
    }

    public function testDetectsExistingDatabasesForEveryDriver(): void
    {
        $app = $this->newApp();
        [$command] = $this->makeCommand($app);

        $app->set('dsn.sql', ['driver' => 'sqlite']);
        $this->assertTrue($this->callMethod($command, 'databaseExists', 'omega'));

        $pgsql = new ScriptedSchemaConnection('omega');
        $pgsql->whenQueryContains('pg_database', [['total' => '1']]);
        $app->set('dsn.sql', ['driver' => 'pgsql']);
        $app->set(SchemaConnection::class, $pgsql);
        $this->assertTrue($this->callMethod($command, 'databaseExists', 'omega'));

        $mysql = new ScriptedSchemaConnection('omega');
        $app->set('dsn.sql', 'not-an-array');
        $app->set(SchemaConnection::class, $mysql);

        $mysql->whenQueryContains('information_schema.schemata', [['total' => '2']]);
        $this->assertTrue($this->callMethod($command, 'databaseExists', 'omega'));

        $mysql->whenQueryContains('information_schema.schemata', []);
        $this->assertFalse($this->callMethod($command, 'databaseExists', 'omega'));

        $mysql->whenQueryContains('information_schema.schemata', [['total' => 'nope']]);
        $this->assertFalse($this->callMethod($command, 'databaseExists', 'omega'));

        $mysql->whenQueryContains('information_schema.schemata', [['total' => 0]]);
        $this->assertFalse($this->callMethod($command, 'databaseExists', 'omega'));

        $app->set('dsn.sql', ['driver' => 123]);
        $mysql->whenQueryContains('information_schema.schemata', [['total' => '3']]);
        $this->assertTrue($this->callMethod($command, 'databaseExists', 'omega'));

        $app->set('dsn.sql', []);
        $this->assertTrue($this->callMethod($command, 'databaseExists', 'omega'));

        $app->set('dsn.sql', ['driver' => null]);
        $this->assertTrue($this->callMethod($command, 'databaseExists', 'omega'));

        $app->set('dsn.sql', ['driver' => 'mysql']);
        $this->assertTrue($this->callMethod($command, 'databaseExists', 'omega'));

        $app->set('dsn.sql', ['driver' => 'oracle']);
        $this->assertTrue($this->callMethod($command, 'databaseExists', 'omega'));

        $app->flush();
    }

    public function testAllowsRunningInDevelopmentOrWhenForced(): void
    {
        $dev = $this->newApp('dev');
        [$devCommand] = $this->makeCommand($dev);
        $this->assertTrue($this->callMethod($devCommand, 'runInDev'));

        $production = $this->newApp();
        [$forced] = $this->makeCommand($production, ['--force' => true]);
        $this->assertTrue($this->callMethod($forced, 'runInDev'));

        [$plain] = $this->makeCommand($production);
        $this->assertFalse($this->callMethod($plain, 'runInDev'));

        $dev->flush();
        $production->flush();
    }

    public function testAsksForConfirmationInProduction(): void
    {
        $app = $this->newApp();
        [$command] = $this->makeCommand($app);
        (new CommandTester($command))->run([], ['y']);
        $this->assertTrue($this->callMethod($command, 'runInDev', 'Continue?'));

        [$declined] = $this->makeCommand($app);
        (new CommandTester($declined))->run([], ['n']);
        $this->assertFalse($this->callMethod($declined, 'runInDev', 'Continue?'));

        $app->flush();
    }

    public function testCollectsPendingMigrationsFromConfiguredAndVendorPaths(): void
    {
        $app = $this->newApp();
        $dir = $this->makeMigrationDir($app);
        $this->writeMigration($dir, 'one');
        mkdir($dir . '/nested', 0777, true);

        $vendorDir = sys_get_temp_dir() . '/omegamig-vendor-' . bin2hex(random_bytes(4));
        mkdir($vendorDir . '/nested', 0777, true);

        (new \ReflectionProperty(AbstractMigration::class, 'vendorPaths'))
            ->setValue(null, [$dir . '/missing-vendor', $vendorDir]);

        $connection = $this->attachDatabase($app, []);
        [$command] = $this->makeCommand($app);

        $batch = false;
        $migrate = $this->callBaseMigrate($command, $batch, true);

        $this->assertSame(0, $batch);
        $this->assertTrue($migrate->has('one'));
        $this->assertSame(0, $this->batchOf($migrate, 'one'));
        $this->assertNotEmpty($connection->queries);

        $app->flush();
    }

    public function testFiltersExecutedMigrationsByBatchAndAvoidsRegistering(): void
    {
        $app = $this->newApp();
        $dir = $this->makeMigrationDir($app);
        $this->writeMigration($dir, 'one');
        $this->writeMigration($dir, 'two');
        $this->writeMigration($dir, 'three');
        $this->writeMigration($dir, 'four');

        $connection = $this->attachDatabase($app, [
            ['migration' => 'one', 'batch' => 2],
            ['migration' => 'two', 'batch' => 3],
            ['migration' => 'three', 'batch' => 5],
        ]);
        [$command] = $this->makeCommand($app);

        $batch = 3;
        $migrate = $this->callBaseMigrate($command, $batch, false);

        $this->assertSame(3, $batch);
        $this->assertTrue($migrate->has('one'));
        $this->assertSame(2, $this->batchOf($migrate, 'one'));
        $this->assertTrue($migrate->has('two'));
        $this->assertFalse($migrate->has('three'));
        $this->assertTrue($migrate->has('four'));
        $this->assertSame(6, $this->batchOf($migrate, 'four'));

        foreach ($connection->queries as $query) {
            $this->assertStringNotContainsString('INSERT', $query);
        }

        $app->flush();
    }

    public function testReportsWhenThePathMigrationsBindingIsNotAString(): void
    {
        $app = $this->newApp();
        $app->set('path.migrations', 123);
        $this->attachDatabase($app, []);

        [$command, $output] = $this->makeCommand($app);
        $batch = false;
        $migrate = $this->callBaseMigrate($command, $batch, true);

        $this->assertTrue($migrate->isEmpty());
        $this->assertStringContainsString('path.migrations', $output->fetch());

        $app->flush();
    }

    public function testRunsThePendingBatchAndSeedsThroughTheConsoleApplication(): void
    {
        $app = $this->newApp('dev');
        $dir = $this->makeMigrationDir($app);
        $this->writeMigration($dir, 'one');

        $this->attachDatabase($app, []);

        [$command, $output] = $this->makeCommand($app, [
            '--seed'           => true,
            '--seed-namespace' => 'App\\Seeder',
        ]);

        $seed = new RecordingSeedCommand();
        $seed->status = 7;
        $console = new ConsoleApplication();
        $console->addCommands([$seed]);
        $command->setApplication($console);

        $this->assertSame(7, $this->callMethod($command, 'migration', false));
        $this->assertSame(['App\\Seeder'], $seed->namespaces);
        $display = $output->fetch();
        $this->assertStringContainsString('Running migrations', $display);
        $this->assertStringContainsString('DONE', $display);

        $app->flush();
    }

    public function testRunsThePendingBatchSilentlyWithoutAPrompt(): void
    {
        $app = $this->newApp();
        $dir = $this->makeMigrationDir($app);
        $this->writeMigration($dir, 'one');

        $this->attachDatabase($app, []);

        [$command, $output] = $this->makeCommand($app);

        $this->assertSame(AbstractMigration::SUCCESS, $this->callMethod($command, 'migration', true));
        $this->assertStringContainsString('DONE', $output->fetch());

        $app->flush();
    }

    public function testPrintsTheUpQueriesInDryRunMode(): void
    {
        $app = $this->newApp('dev');
        $dir = $this->makeMigrationDir($app);
        $this->writeMigration($dir, 'one');

        $this->attachDatabase($app, []);

        [$command, $output] = $this->makeCommand($app, ['--dry-run' => true]);

        $this->assertSame(AbstractMigration::SUCCESS, $this->callMethod($command, 'migration', false));
        $this->assertStringContainsString('UP one', $output->fetch());

        $app->flush();
    }

    public function testReturnsInvalidWhenTheProductionConfirmationIsDeclined(): void
    {
        $app = $this->newApp();
        $dir = $this->makeMigrationDir($app);
        $this->writeMigration($dir, 'one');

        $this->attachDatabase($app, []);

        [$command, $output] = $this->makeCommand($app, [], false);

        $this->assertSame(AbstractMigration::INVALID, $this->callMethod($command, 'migration', false));

        $app->flush();
    }

    public function testReportsWhenThereIsNothingToMigrate(): void
    {
        $app = $this->newApp('dev');
        $this->makeMigrationDir($app);

        $this->attachDatabase($app, []);

        [$command, $output] = $this->makeCommand($app);

        $this->assertSame(AbstractMigration::SUCCESS, $this->callMethod($command, 'migration', false));
        $this->assertStringContainsString('Nothing to migrate.', $output->fetch());

        $app->flush();
    }

    public function testReportsAFailureWhenAnUpQueryThrows(): void
    {
        $app = $this->newApp('dev');
        $dir = $this->makeMigrationDir($app);
        $this->writeMigration($dir, 'one');

        $this->attachDatabase($app, []);

        ScriptedMigrationQuery::$fail = true;
        ScriptedMigrationQuery::$message = 'up failure';

        [$command, $output] = $this->makeCommand($app);

        $this->assertSame(AbstractMigration::FAILURE, $this->callMethod($command, 'migration', false));
        $this->assertStringContainsString('up failure', $output->fetch());

        $app->flush();
    }

    public function testSeedingReturnsEarlyForDryRunsAndDisabledSeeding(): void
    {
        $app = $this->newApp('dev');

        [$dryRun] = $this->makeCommand($app, ['--dry-run' => true, '--seed' => true]);
        $this->assertSame(AbstractMigration::SUCCESS, $this->callMethod($dryRun, 'seed'));

        [$disabled] = $this->makeCommand($app);
        $this->assertSame(AbstractMigration::SUCCESS, $this->callMethod($disabled, 'seed'));

        $app->flush();
    }

    public function testSeedsWithoutANamespace(): void
    {
        $app = $this->newApp('dev');

        [$command] = $this->makeCommand($app, ['--seed' => true]);

        $seed = new RecordingSeedCommand();
        $console = new ConsoleApplication();
        $console->addCommands([$seed]);
        $command->setApplication($console);

        $this->assertSame(0, $this->callMethod($command, 'seed'));
        $this->assertSame([null], $seed->namespaces);

        $app->flush();
    }

    public function testRollbacksAllMigrationsWhenNoBatchIsGiven(): void
    {
        $app = $this->newApp();
        $dir = $this->makeMigrationDir($app);
        $this->writeMigration($dir, 'one');
        $this->writeMigration($dir, 'two');

        $this->attachDatabase($app, [
            ['migration' => 'one', 'batch' => 2],
            ['migration' => 'two', 'batch' => 3],
        ]);

        [$command, $output] = $this->makeCommand($app);

        $this->assertSame(AbstractMigration::SUCCESS, $this->callMethod($command, 'rollbacks', false, 0));
        $this->assertContains('DOWN one', ScriptedMigrationQuery::$executions);
        $this->assertContains('DOWN two', ScriptedMigrationQuery::$executions);
        $display = $output->fetch();
        $this->assertStringContainsString('DONE', $display);

        $app->flush();
    }

    public function testRollbacksAppliesTheBatchWindowAndPrintsDryRunQueries(): void
    {
        $app = $this->newApp();
        $dir = $this->makeMigrationDir($app);
        $this->writeMigration($dir, 'one');
        $this->writeMigration($dir, 'two');

        $this->attachDatabase($app, [
            ['migration' => 'one', 'batch' => 1],
            ['migration' => 'two', 'batch' => 5],
        ]);

        [$command, $output] = $this->makeCommand($app, ['--dry-run' => true]);

        $this->assertSame(AbstractMigration::SUCCESS, $this->callMethod($command, 'rollbacks', 5, 3));
        $display = $output->fetch();
        $this->assertStringContainsString('DOWN two', $display);
        $this->assertStringNotContainsString('DOWN one', $display);

        $app->flush();
    }

    public function testRollbacksFailsWhenADownQueryThrows(): void
    {
        $app = $this->newApp();
        $dir = $this->makeMigrationDir($app);
        $this->writeMigration($dir, 'one');

        $this->attachDatabase($app, [
            ['migration' => 'one', 'batch' => 2],
        ]);

        ScriptedMigrationQuery::$fail = true;
        ScriptedMigrationQuery::$message = 'down failure';

        [$command, $output] = $this->makeCommand($app);

        $this->assertSame(AbstractMigration::FAILURE, $this->callMethod($command, 'rollbacks', false, 0));
        $display = $output->fetch();
        $this->assertStringContainsString('down failure', $display);
        $this->assertStringContainsString('FAIL', $display);

        $app->flush();
    }

    public function testRollbacksTreatsAMissingTableAsSuccess(): void
    {
        $app = $this->newApp();
        $dir = $this->makeMigrationDir($app);
        $this->writeMigration($dir, 'one');

        $this->attachDatabase($app, [
            ['migration' => 'one', 'batch' => 2],
        ]);

        ScriptedMigrationQuery::$fail = true;
        ScriptedMigrationQuery::$message = 'Base table or view not found: 1146';

        [$command, $output] = $this->makeCommand($app);

        $this->assertSame(AbstractMigration::SUCCESS, $this->callMethod($command, 'rollbacks', false, 0));
        $this->assertStringContainsString('DONE', $output->fetch());

        $app->flush();
    }

    public function testRollbacksFailsWhenTheMigrationRecordCannotBeDeleted(): void
    {
        $app = $this->newApp();
        $dir = $this->makeMigrationDir($app);
        $this->writeMigration($dir, 'one');

        $connection = $this->attachMigrationConnection($app, [
            ['migration' => 'one', 'batch' => 2],
        ]);
        $connection->affectedRows = 0;

        [$command, $output] = $this->makeCommand($app);

        $this->assertSame(AbstractMigration::FAILURE, $this->callMethod($command, 'rollbacks', false, 0));
        $this->assertStringContainsString('FAIL', $output->fetch());

        $app->flush();
    }

    public function testWritesMigrationProgressLinesWithAndWithoutDots(): void
    {
        $app = $this->newApp();

        [$command, $output] = $this->makeCommand($app);
        $this->callMethod($command, 'migrationOutputLine', 'short', true);

        $display = $output->fetch();
        $this->assertStringContainsString('short', $display);
        $this->assertStringContainsString('DONE', $display);
        $this->assertStringContainsString('...', $display);

        $this->callMethod($command, 'migrationOutputLine', str_repeat('x', 70), false);
        $this->assertStringContainsString('FAIL', $output->fetch());

        $this->callMethod($command, 'migrationOutputLine', str_repeat('y', 70), true);
        $this->assertStringContainsString('DONE', $output->fetch());

        $app->flush();
    }

    public function testSchemaQueriesKeepsOnlyQueryInstances(): void
    {
        $app = $this->newApp();
        [$command] = $this->makeCommand($app);

        $query = new ScriptedMigrationQuery('SELECT 1');

        /** @var Collection<array-key, mixed> $result */
        $result = $this->callMethod($command, 'schemaQueries', [
            'up'   => [$query, 'not-a-query', new \stdClass()],
            'down' => [],
        ], 'up');

        $this->assertInstanceOf(Collection::class, $result);
        $this->assertSame(1, $result->length());
        $this->assertSame($query, $result->get(0));

        $schemaQueries = fn (mixed $entries): Collection => $this->callCollection(
            $command,
            'schemaQueries',
            $entries,
            'up'
        );

        $this->assertTrue($schemaQueries('not-an-array')->isEmpty());
        $this->assertTrue($schemaQueries(['down' => []])->isEmpty());
        $this->assertTrue($schemaQueries([])->isEmpty());
        $this->assertTrue($schemaQueries(['up' => []])->isEmpty());
        $this->assertTrue($schemaQueries(['up' => 'not-an-array-section'])->isEmpty());

        $second = new ScriptedMigrationQuery('SELECT 2');
        $this->assertSame(2, $schemaQueries(['up' => [$query, 'x', null, $second]])->length());
        $this->assertSame(1, $schemaQueries(['up' => ['x', $query]])->length());
        $this->assertTrue($schemaQueries(['up' => ['x', 1, null]])->isEmpty());

        $app->flush();
    }

    public function testMapsMigrationRowsToTheirBatchNumbers(): void
    {
        $app = $this->newApp();
        $this->attachDatabase($app, [
            ['migration' => 'alpha', 'batch' => 1],
            ['migration' => 'beta', 'batch' => '2'],
            ['batch' => 3],
            ['migration' => 123, 'batch' => 'nope'],
            ['migration' => 'gamma'],
        ]);

        [$command] = $this->makeCommand($app);
        $table = $this->callCollection($command, 'getMigrationTable');

        $this->assertSame(1, $table->get('alpha'));
        $this->assertSame(2, $table->get('beta'));
        $this->assertSame(0, $table->get(''));
        $this->assertSame(0, $table->get('gamma'));

        $app->flush();
    }

    /**
     * Build an application rooted in a fresh temporary directory.
     *
     * @param string $environment Application environment.
     * @return Application The application instance.
     */
    private function newApp(string $environment = 'production'): Application
    {
        $base = sys_get_temp_dir() . '/omegamig-' . bin2hex(random_bytes(4));
        mkdir($base, 0777, true);

        $app = new Application($base);
        $app->set('environment', $environment);

        return $app;
    }

    /**
     * Create the migrations directory for the given application.
     *
     * @param Application $app The application instance.
     * @return string The migrations directory path.
     */
    private function makeMigrationDir(Application $app): string
    {
        $dir = sys_get_temp_dir() . '/omegamig-dir-' . bin2hex(random_bytes(4));
        mkdir($dir, 0777, true);
        $app->set('path.migrations', $dir);

        return $dir;
    }

    /**
     * Write a scripted migration file.
     *
     * @param string $dir  The migrations directory.
     * @param string $name The migration name.
     */
    private function writeMigration(string $dir, string $name): void
    {
        $code = "<?php\n\n"
            . "declare(strict_types=1);\n\n"
            . "use Tests\\Console\\Commands\\Fixtures\\ScriptedMigrationQuery;\n\n"
            . "return [\n"
            . "    'up' => [new ScriptedMigrationQuery('UP " . $name . "')],\n"
            . "    'down' => [new ScriptedMigrationQuery('DOWN " . $name . "')],\n"
            . "];\n";

        file_put_contents($dir . '/' . $name . '.php', $code);
    }

    /**
     * Attach a scripted database connection and the migration table rows.
     *
     * @param Application           $app  The application instance.
     * @param array<int, array<string, mixed>> $rows Migration table rows.
     * @return ScriptedConnection The attached connection.
     */
    private function attachDatabase(Application $app, array $rows): ScriptedConnection
    {
        $connection = new ScriptedConnection('omega_test');
        $connection->whenQueryContains('migration', $rows);

        $app->set('database', $connection);
        AbstractFacade::setFacadeBase($app);

        return $connection;
    }

    /**
     * Attach a scripted connection with a configurable affected-row count.
     *
     * @param Application $app  The application instance.
     * @param array<int, array<string, mixed>> $rows Migration table rows.
     * @return ScriptedMigrationConnection The attached connection.
     */
    private function attachMigrationConnection(Application $app, array $rows): ScriptedMigrationConnection
    {
        $connection = new ScriptedMigrationConnection('omega_test');
        $connection->whenQueryContains('migration', $rows);

        $app->set('database', $connection);
        AbstractFacade::setFacadeBase($app);

        return $connection;
    }

    /**
     * Build a harness command with initialized input, output and terminal.
     *
     * @param Application $app         The application instance.
     * @param array<string, mixed> $parameters Input parameters.
     * @param bool $interactive Whether the input is interactive.
     * @return array{0: AbstractMigrationHarness, 1: BufferedOutput}
     */
    private function makeCommand(Application $app, array $parameters = [], bool $interactive = true): array
    {
        $command = new AbstractMigrationHarness();
        $command->app = $app;

        $input = new ArrayInput($parameters, $command->getDefinition());
        $input->setInteractive($interactive);

        $output = new BufferedOutput();

        $properties = new ReflectionObject($command);
        $properties->getProperty('input')->setValue($command, $input);
        $properties->getProperty('output')->setValue($command, $output);
        $properties->getProperty('io')->setValue($command, new Style($input, $output));
        $properties->getProperty('terminal')->setValue($command, new Terminal());

        return [$command, $output];
    }

    /**
     * Invoke a protected method.
     *
     * @param AbstractMigrationHarness $command The command under test.
     * @param string $method The method name.
     * @param mixed ...$arguments Method arguments.
     * @return mixed The method return value.
     */
    private function callMethod(AbstractMigrationHarness $command, string $method, mixed ...$arguments): mixed
    {
        return (new ReflectionMethod($command, $method))->invoke($command, ...$arguments);
    }

    /**
     * Invoke a protected method that returns a collection.
     *
     * @param AbstractMigrationHarness $command The command under test.
     * @param string $method The method name.
     * @param mixed ...$arguments Method arguments.
     * @return Collection<int|string, mixed> The collection result.
     */
    private function callCollection(
        AbstractMigrationHarness $command,
        string $method,
        mixed ...$arguments
    ): Collection {
        $result = $this->callMethod($command, $method, ...$arguments);

        if (!$result instanceof Collection) {
            throw new \RuntimeException('Expected a collection result.');
        }

        return $result;
    }

    /**
     * Read the batch number recorded for a collected migration.
     *
     * @param Collection<string, array<string, string|int>> $migrate The collected migrations.
     * @param string $key The migration key.
     * @return mixed The recorded batch.
     */
    private function batchOf(Collection $migrate, string $key): mixed
    {
        $row = $migrate->get($key);

        if (!is_array($row)) {
            throw new \RuntimeException('Expected a migration row.');
        }

        return $row['batch'] ?? null;
    }

    /**
     * Invoke baseMigrate(), preserving its by-reference batch argument.
     *
     * @param AbstractMigrationHarness $command The command under test.
     * @param false|int $batch The batch argument.
     * @param bool $register Whether to register new migrations.
     * @return Collection<string, array<string, string|int>> The collected migrations.
     */
    private function callBaseMigrate(
        AbstractMigrationHarness $command,
        false|int &$batch,
        bool $register = true
    ): Collection {
        $method = new ReflectionMethod($command, 'baseMigrate');
        $arguments = [&$batch, $register];

        /** @var Collection<string, array<string, string|int>> $migrate */
        $migrate = $method->invokeArgs($command, $arguments);

        return $migrate;
    }
}
