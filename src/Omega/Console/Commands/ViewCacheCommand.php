<?php

declare(strict_types=1);

namespace Omega\Console\Commands;

use Omega\Console\AbstractCommand;
use Omega\Console\Attribute\AsCommand;
use Omega\Console\Helpers\SpinnerProgress;
use Omega\Console\Traits\InteractWithFilesystemTrait;
use Omega\Text\Str;
use Omega\View\Templator;
use RuntimeException;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

use function array_walk;
use function count;
use function is_string;

#[AsCommand(
    name: 'view:cache',
    description: 'Compile all view templates',
    options: [
        'prefix' => ['p', InputOption::VALUE_REQUIRED, 'File pattern to stored in cache', '*.php']
    ]
)]
final class ViewCacheCommand extends AbstractCommand
{
    use InteractWithFilesystemTrait;

    public function __invoke(): int
    {
        $viewPath = $this->app->get('path.view');
        if (!is_string($viewPath)) {
            $this->io->error('The "path.view" binding must resolve to a string path.');
            return self::FAILURE;
        }

        $prefix = $this->getOption('prefix');
        if (!is_string($prefix)) {
            $prefix = '*.php';
        }

        $files = $this->findFiles($viewPath, $prefix);

        if (empty($files)) {
            $this->io->warning('No view files found.');
            return self::SUCCESS;
        }

        /** @var Templator $templator */
        $templator = $this->app->get(Templator::class);
        $progressBar = $this->io->progressBar(count($files), 'Compiling views...');
        $progressBar->start();

        try {
            array_walk(
                $files,
                function (string $file) use ($viewPath, $progressBar, $templator): void {
                    $relativeName = Str::replace($file, $viewPath, '');
                    $progressBar->advance();

                    try {
                        $templator->compile($relativeName);
                    } catch (Throwable $e) {
                        throw new RuntimeException(
                            "Error compiling {$relativeName}: " . $e->getMessage(),
                            0,
                            $e
                        );
                    }
                }
            );
        } catch (RuntimeException $e) {
            $progressBar->clear();
            $this->io->error($e->getMessage());

            return self::FAILURE;
        }

        $progressBar->finish();
        $this->io->newLine(2);
        $this->io->info("View cache built successfully.");

        return self::SUCCESS;
    }
}
