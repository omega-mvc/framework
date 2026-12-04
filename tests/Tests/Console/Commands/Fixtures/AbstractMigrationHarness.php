<?php

declare(strict_types=1);

namespace Tests\Console\Commands\Fixtures;

use Omega\Console\Attribute\AsCommand;
use Omega\Console\Commands\AbstractMigration;
use Symfony\Component\Console\Input\InputOption;

/**
 * Concrete harness exposing the protected migration building blocks to tests.
 */
#[AsCommand(
    name: 'test:migration',
    description: 'Harness for the AbstractMigration test suite',
    options: [
        'database'       => ['d', InputOption::VALUE_OPTIONAL, 'Database name'],
        'force'          => ['f', InputOption::VALUE_NONE, 'Force the operation'],
        'dry-run'        => [null, InputOption::VALUE_NONE, 'Only print the SQL'],
        'seed'           => [null, InputOption::VALUE_NONE, 'Seed after migrating'],
        'seed-namespace' => [null, InputOption::VALUE_OPTIONAL, 'Seeder namespace'],
    ]
)]
final class AbstractMigrationHarness extends AbstractMigration
{
    /**
     * {@inheritdoc}
     */
    public function __invoke(): int
    {
        return self::SUCCESS;
    }
}
