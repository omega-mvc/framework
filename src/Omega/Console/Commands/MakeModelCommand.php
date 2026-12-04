<?php

declare(strict_types=1);

namespace Omega\Console\Commands;

use Omega\Console\Attribute\AsCommand;
use Omega\Database\Facades\DB;
use Omega\DocBlockGenerator\Generate;
use Omega\DocBlockGenerator\Property;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

use function array_walk;
use function file_exists;
use function file_put_contents;
use function is_string;
use function Omega\Application\path;
use function strtolower;
use function trim;
use function ucfirst;

#[AsCommand(
    name: 'make:model',
    description: 'Generates a new model class representing a database table',
    arguments: [
        'name' => [InputArgument::REQUIRED, 'The name of the model']
    ],
    options: [
        'table-name' => ['t', InputOption::VALUE_REQUIRED, 'Set table column when creating model'],
        'force'      => ['f', InputOption::VALUE_NONE, 'Force to create template even if it exists']
    ]
)]
final class MakeModelCommand extends AbstractMakeCommand
{
    public function __invoke(): int
    {
        $this->io->info('Making model file...');

        $name = $this->resolveName($this->getArgument('name'));

        if ($name === null) {
            $this->io->error('The "name" argument must be a non-empty string.');
            return self::FAILURE;
        }

        $modelPath = $this->app->get('path.model');

        if (!is_string($modelPath)) {
            $this->io->error("The \"path.model\" binding must resolve to a string path.");
            return self::FAILURE;
        }

        $modelLocation = $modelPath . $name . '.php';

        if (!$this->canCreateAt($modelLocation)) {
            return self::FAILURE;
        }

        $this->io->info("Creating Model class in {$modelLocation}");

        $class = new Generate($name);
        $class->customizeTemplate(
            "<?php\n\ndeclare(strict_types=1);\n{{before}}{{comment}}\n{{rule}}class\40{{head}}\n{\n{{body}}}{{end}}"
        );
        $class->tabSize(4);
        $class->tabIndent(' ');
        $class->setEndWithNewLine();
        $class->namespace('App\\Models');
        $class->uses(['Omega\Database\Model\Model']);
        $class->extend('Model');

        [$tableName, $primaryKey] = $this->tableMetadata($class, $name);

        $class->addProperty('tableName')
            ->visibility(Property::PROTECTED_)
            ->dataType('string')
            ->expecting(" = '{$tableName}'");

        $class->addProperty('primaryKey')
            ->visibility(Property::PROTECTED_)
            ->dataType('string')
            ->expecting(" = '{$primaryKey}'");

        if (file_put_contents($modelLocation, $class->generate()) === false) {
            $this->io->error('Failed to write model file to disk.');
            return self::FAILURE;
        }

        $displayPath = path('app.Models') . $name;
        $this->io->success("Model [{$displayPath}] created successfully.");

        return self::SUCCESS;
    }

    private function resolveName(mixed $name): ?string
    {
        if (!is_string($name)) {
            return null;
        }

        if (trim($name) === '') {
            return null;
        }

        return ucfirst($name);
    }

    private function canCreateAt(string $location): bool
    {
        if (!file_exists($location)) {
            return true;
        }

        if ($this->getOption('force')) {
            return true;
        }

        $this->io->warning('File already exists.');
        $this->io->error('Failed to create model file. Use --force to overwrite.');
        return false;
    }

    private function configuredTableName(): ?string
    {
        /** @var string|null $option */
        $option = $this->getOption('table-name');

        if (!$option) {
            return null;
        }

        return $option;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function tableMetadata(Generate $class, string $name): array
    {
        $tableName  = strtolower($name);
        $primaryKey = 'id';

        $configured = $this->configuredTableName();

        if ($configured === null) {
            return [$tableName, $primaryKey];
        }

        $tableName = $configured;
        $this->io->info("Getting information from table [{$tableName}]...");

        return $this->tableInfoMetadata($class, $tableName, $primaryKey);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function tableInfoMetadata(Generate $class, string $tableName, string $primaryKey): array
    {
        try {
            /** @var array<mixed> $tableInfo */
            $tableInfo = DB::table($tableName)->info();
        } catch (Throwable $th) {
            $this->io->warning('Database warning: ' . $th->getMessage());
            return [$tableName, $primaryKey];
        }

        return [$tableName, $this->addColumns($class, $tableInfo, $primaryKey)];
    }

    /**
     * @param array<mixed> $columns
     */
    private function addColumns(Generate $class, array $columns, string $primaryKey): string
    {
        array_walk($columns, function (mixed $column) use ($class, &$primaryKey): void {
            $columnPrimaryKey = $this->addColumn($class, $column);

            if ($columnPrimaryKey === null) {
                return;
            }

            $primaryKey = $columnPrimaryKey;
        });

        return $primaryKey;
    }

    /**
     * @param mixed $column
     */
    private function addColumn(Generate $class, mixed $column): ?string
    {
        if (!is_array($column)) {
            return null;
        }

        $columnName = $this->columnName($column);

        if ($columnName === null) {
            return null;
        }

        $class->addComment('@property mixed $' . $columnName);

        if ($this->isPrimary($column)) {
            return $columnName;
        }

        return null;
    }

    /**
     * @param array<mixed> $column
     */
    private function columnName(array $column): ?string
    {
        $name = $column['COLUMN_NAME'] ?? null;

        if (!is_string($name)) {
            return null;
        }

        return $name;
    }

    /**
     * @param array<mixed> $column
     */
    private function isPrimary(array $column): bool
    {
        $key = $column['COLUMN_KEY'] ?? null;

        if (!is_string($key)) {
            return false;
        }

        return $key === 'PRI';
    }
}
