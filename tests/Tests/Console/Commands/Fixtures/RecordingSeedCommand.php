<?php

declare(strict_types=1);

namespace Tests\Console\Commands\Fixtures;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Records the parameters of the internal `db:seed` call.
 */
final class RecordingSeedCommand extends Command
{
    /** @var list<string|null> */
    public array $namespaces = [];

    public int $status = 0;

    protected function configure(): void
    {
        $this->setName('db:seed');
        $this->addOption('name-space', null, InputOption::VALUE_OPTIONAL);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $namespace = $input->getOption('name-space');
        $this->namespaces[] = is_string($namespace) ? $namespace : null;

        return $this->status;
    }
}
