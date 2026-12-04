<?php

declare(strict_types=1);

namespace Omega\Console\Commands;

use Omega\Collection\Collection;
use Omega\Console\Attribute\AsCommand;
use Omega\Database\Schema\Query;
use Omega\Container\Exceptions\BindingResolutionException;
use Omega\Container\Exceptions\CircularAliasException;
use Omega\Container\Exceptions\EntryNotFoundException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use DirectoryIterator;
use ReflectionException;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

use function array_walk;
use function is_dir;
use function is_file;
use function is_string;
use function pathinfo;
use function rtrim;
use function scandir;

#[AsCommand(
    name: 'migrate:fresh',
    description: 'Drop database and run migrations from scratch',
    options: [
        'force'    => ['f', InputOption::VALUE_NONE, 'Force the operation to run when in production'],
        'dry-run'  => [null, InputOption::VALUE_NONE, 'Dump the SQL queries without executing'],
        'seed'     => [null, InputOption::VALUE_NONE, 'Seed the database after migrating'],
        'seed-namespace' => [null, InputOption::VALUE_OPTIONAL, 'The namespace of the seeder class'],
        'yes'      => ['y', InputOption::VALUE_NONE, 'Do not ask for confirmation (Assume "yes")'],
        'database' => ['d', InputOption::VALUE_OPTIONAL, 'The database connection to use']
    ]
)]
final class MigrateFreshCommand extends AbstractMigration
{
    /**
     * Drops and recreates the database, then runs all migrations from scratch.
     *
     * This method is typically used to reset the database to a clean state
     * and apply all migrations in order. It respects the `$silent` flag
     * to suppress prompts and output, and the `--dry-run` option to
     * preview SQL queries without executing them.
     *
     * @return int Exit code indicating the result of running migrations:
     *             0 on success, 2 if aborted due to environment or user confirmation failure,
     *             1 on general failure.
     * @throws BindingResolutionException Thrown when resolving a binding fails.
     * @throws CircularAliasException Thrown when alias resolution loops recursively.
     * @throws ContainerExceptionInterface Thrown on general container errors, e.g., service not retrievable.
     * @throws EntryNotFoundException Thrown when no entry exists for the identifier.
     * @throws NotFoundExceptionInterface Thrown if the requested schema connection service is not in the container.
     * @throws ReflectionException Thrown when the requested class or interface cannot be reflected.
     * @throws Throwable
     */
    public function __invoke(): int
    {
        if (!$this->runInDev('<fg=red;options=bold>Running migration/database in production?</> Continue?')) {
            return self::INVALID;
        }

        if ($this->getOption('dry-run')) {
            return $this->freshDryRun();
        }

        if (($drop = $this->call('db:wipe', ['--no-interact' => true])) > 0) {
            return $drop;
        }

        if (($create = $this->call('db:create', ['--no-interact' => true])) > 0) {
            return $create;
        }

        if (($init = $this->call('migrate:init')) > 0) {
            return $init;
        }

        $this->io->title('Running migration');

        $batch   = false;
        $migrate = $this->baseMigrate($batch)->sort()->all();
        array_walk($migrate, fn (array $val, string $key): null => $this->runUpMigration($key, $val));

        $this->io->newLine();

        return $this->seed();
    }

    /**
     * Execute the `up` queries of a single migration and print its status.
     *
     * @param string               $key The migration name.
     * @param array<string, mixed> $val The migration metadata containing `file_name`.
     *
     * @return null
     */
    private function runUpMigration(string $key, array $val): null
    {
        $schema = require $val['file_name'];
        $up     = $this->schemaQueries($schema, 'up');

        try {
            $success = $up->every(fn (Query $item): bool => $item->execute());
        } catch (Throwable $th) {
            $this->io->newLine();
            $this->io->error($th->getMessage());
            $success = false;
        }

        $this->migrationOutputLine($key, $success);

        return null;
    }

    /**
     * Preview the SQL of every migration without touching the database.
     *
     * A fresh run re-executes every migration from scratch, so the preview
     * lists the `up` queries of all migration files currently on disk.
     *
     * @return int Always `0` on success.
     */
    private function freshDryRun(): int
    {
        $migrationsPath = $this->app->get('path.migrations');

        if (!is_string($migrationsPath)) {
            $this->io->error("The \"path.migrations\" binding must resolve to a string path.");
            return self::FAILURE;
        }

        $migrate = $this->collectMigrationFiles($migrationsPath);

        $this->io->title('Running migration');

        $sorted = $migrate->sort()->all();
        array_walk($sorted, fn (string $filePath): null => $this->printMigrationQueries($filePath));

        return self::SUCCESS;
    }

    /**
     * Collect all migration files from the configured and vendor paths.
     *
     * @param string $migrationsPath The primary migrations directory.
     *
     * @return Collection<string, string>
     */
    private function collectMigrationFiles(string $migrationsPath): Collection
    {
        $migrate = new Collection([]);
        $paths   = [$migrationsPath, ...static::$vendorPaths];

        array_walk($paths, function (string $dir) use ($migrate): void {
            $this->collectMigrationsFromDirectory($dir, $migrate);
        });

        return $migrate;
    }

    /**
     * Collect migration files from a single directory into the given collection.
     *
     * @param string                    $dir     The directory to scan.
     * @param Collection<string, string> $migrate The collection to populate.
     */
    private function collectMigrationsFromDirectory(string $dir, Collection $migrate): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $entries = @scandir($dir);
        if ($entries === false) {
            return;
        }

        array_walk($entries, function (string $entry) use ($dir, $migrate): void {
            $this->collectMigrationFile($entry, $dir, $migrate);
        });
    }

    /**
     * Add a single migration file to the collection if it is a valid file.
     *
     * @param string                    $entry   The file name.
     * @param string                    $dir     The containing directory.
     * @param Collection<string, string> $migrate The collection to populate.
     */
    private function collectMigrationFile(string $entry, string $dir, Collection $migrate): void
    {
        if ($entry === '.') {
            return;
        }

        if ($entry === '..') {
            return;
        }

        $filePath = rtrim($dir, '/') . '/' . $entry;
        if (!is_file($filePath)) {
            return;
        }

        $migrate->set(
            pathinfo($entry, PATHINFO_FILENAME),
            $filePath
        );
    }

    /**
     * Print the `up` queries of a migration file.
     *
     * @param string $filePath The migration file path.
     *
     * @return null
     */
    private function printMigrationQueries(string $filePath): null
    {
        $schema = require $filePath;
        $up     = $this->schemaQueries($schema, 'up');

        $up->each(function (Query $item): bool {
            $this->io->writeln("<fg=gray>{$item->__toString()}</>");
            $this->io->newLine();
            return true;
        });

        return null;
    }
}
