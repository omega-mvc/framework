<?php

declare(strict_types=1);

namespace Omega\Console\Commands;

use Omega\Console\Attribute\AsCommand;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Question\Question;

use function Omega\Application\slash;
use function Omega\Time\now;
use function basename;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function is_dir;
use function is_string;
use function mkdir;
use function str_replace;
use function strtolower;
use function trim;

#[AsCommand(
    name: 'make:migration',
    description: 'Generate a new database migration file',
    arguments: [
        'name'   => [InputArgument::REQUIRED, 'The name of the migration']
    ],
    options: [
        'update' => ['u', InputOption::VALUE_NONE, 'Generate migration file with alter (update)']
    ]
)]
final class MakeMigrationCommand extends AbstractMakeCommand
{
    /**
     * @param string|null $stubPath Optional directory holding the migration stubs.
     */
    public function __construct(private readonly ?string $stubPath = null)
    {
        parent::__construct();
    }

    public function __invoke(): int
    {
        $this->io->info('Making migration...');

        $name = $this->resolveName($this->getArgument('name'));

        if (trim($name) === '') {
            $question = new Question('Please fill the table name');

            $question->setValidator(function (mixed $answer): mixed {
                if (!is_string($answer) || trim($answer) === '') {
                    throw new \RuntimeException('The table name is required.');
                }
                return $answer;
            });

            $question->setMaxAttempts(3);

            $answer = $this->io->askQuestion($question);
            $name   = $this->resolveName($answer);
        }

        $name = strtolower(trim($name));

        // 2. Definizione percorsi e nomi file
        $pathToFile = $this->app->get('path.migrations');

        if (!is_string($pathToFile)) {
            $this->io->error("The \"path.migrations\" binding must resolve to a string path.");
            return self::FAILURE;
        }

        $timestamp  = now()->format('Y_m_d_His');
        $fileName   = "{$pathToFile}{$timestamp}_{$name}.php";

        // 3. Scelta dello Stub
        $stubName = $this->getOption('update') ? 'migration_update.stub' : 'migration.stub';
        $stubPath = $this->stubPath() . $stubName;

        if (!file_exists($stubPath)) {
            $this->io->error("Stub not found at: {$stubPath}");
            return self::FAILURE;
        }

        // 4. Lettura e rimpiazzo
        $template = file_get_contents($stubPath);

        if ($template === false) {
            $this->io->error("Unable to read stub at: {$stubPath}");
            return self::FAILURE;
        }

        $template = str_replace('__table__', $name, $template);

        // 5. Scrittura file
        if (!is_dir($pathToFile)) {
            mkdir($pathToFile, 0755, true);
        }

        if (file_put_contents($fileName, $template) === false) {
            $this->io->error("Can't create migration file in: {$pathToFile}");
            return self::FAILURE;
        }

        $this->io->success("Success! Migration file created: " . basename($fileName));

        return self::SUCCESS;
    }

    /**
     * Normalize an arbitrary argument or answer into a string name.
     *
     * @param mixed $value The raw argument or question answer.
     *
     * @return string The normalized value, or an empty string when not a string.
     */
    private function resolveName(mixed $value): string
    {
        if (!is_string($value)) {
            return '';
        }

        return $value;
    }

    /**
     * Resolve the directory holding the migration stub files.
     *
     * @return string The stub directory path, with a trailing slash.
     */
    private function stubPath(): string
    {
        return $this->stubPath ?? slash(dirname(__DIR__) . '/stubs/');
    }
}
