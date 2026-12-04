<?php

declare(strict_types=1);

namespace Omega\Console\Commands;

use Omega\Console\Attribute\AsCommand;

use function array_walk;
use function max;
use function str_repeat;
use function strlen;

#[AsCommand(
    name: 'migrate:status',
    description: 'Show migration status.'
)]
final class MigrateStatusCommand extends AbstractMigration
{
    /**
     * Display the current migration status and batch numbers.
     *
     * @return int Exit code indicating the result:
     *             always returns 0 after printing migration statuses.
     */
    public function __invoke(): int
    {
        $this->io->note('show migration status');

        $width  = $this->outputWidth();
        $rows   = $this->getMigrationTable()->all();

        array_walk($rows, function (int $batch, string $migrationName) use ($width): void {
            $length = strlen($migrationName) + strlen((string) $batch);

            $line = $migrationName
                . ' '
                . str_repeat('.', max($width - $length, 0))
                . ' '
                . $batch;

            $this->io->text("<fg=default;options=bold>$line</>");
        });

        return self::SUCCESS; // Symfony-style return
    }
}
