<?php

declare(strict_types=1);

namespace Omega\Console\Commands;

use Omega\Console\AbstractCommand;
use Omega\Console\Attribute\AsCommand;
use Omega\Console\Traits\InteractWithFilesystemTrait;
use Omega\Text\Str;
use Omega\View\Templator;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

use function Omega\Application\os_detect;
use function array_diff_key;
use function array_fill_keys;
use function array_keys;
use function array_map;
use function array_walk;
use function clearstatcache;
use function function_exists;
use function is_file;
use function is_string;
use function max;
use function microtime;
use function pcntl_async_signals;
use function pcntl_signal;
use function pcntl_signal_dispatch;
use function round;
use function sprintf;
use function str_repeat;
use function str_replace;
use function strlen;
use function usleep;

use const DIRECTORY_SEPARATOR;

#[AsCommand(
    name: 'view:watch',
    description: 'Watch view files and recompile them on change',
    options: [
        'prefix' => ['p', InputOption::VALUE_REQUIRED, 'File pattern to watch', '*.php']
    ]
)]
final class ViewWatchCommand extends AbstractCommand
{
    use InteractWithFilesystemTrait;

    private bool $shouldExit = false;
    private int $width = 80;
    private string $viewPath = '';

    /** @var array<string, int> Map of view file paths to their last modification timestamps. */
    private array $indexes = [];

    /** @var array<string, array<string, true>> Map of parent views to their dependencies. */
    private array $dependencies = [];

    /** @var array<string, array<string, true>> Map of dependencies to their parent views. */
    private array $dependents = [];

    /**
     * @return int
     */
    public function __invoke(): int
    {
        $viewPath = $this->app->get('path.view');
        if (!is_string($viewPath)) {
            $this->io->error('The "path.view" binding must resolve to a string path.');
            return self::FAILURE;
        }

        $this->viewPath = $viewPath;

        $this->io->info('Watching view files in ' . '<options=bold>' . $this->viewPath . '</>');
        $this->io->info('Press CTRL+C to stop watching.');

        $this->installSignalHandler(os_detect() === 'windows', function_exists('pcntl_async_signals'));

        /** @var Templator $templator */
        $templator = $this->app->get(Templator::class);
        $prefix = $this->normalizePrefix($this->getOption('prefix'));

        $this->indexes = $this->scan($prefix);
        if ([] === $this->indexes) {
            return self::FAILURE;
        }

        $this->precompile($templator);

        while (!$this->shouldExit) {
            $this->tick($templator, $prefix);
            $this->dispatchSignals(function_exists('pcntl_signal_dispatch'));
            usleep(1_000_000);
        }

        return self::SUCCESS;
    }

    /**
     * Install the SIGINT handler when the platform supports it.
     *
     * @param bool $isWindows Whether the current platform is Windows.
     * @param bool $hasPcntl  Whether the pcntl extension is available.
     */
    private function installSignalHandler(bool $isWindows, bool $hasPcntl): void
    {
        if ($isWindows) {
            return;
        }

        if (!$hasPcntl) {
            return;
        }

        pcntl_async_signals(true);
        pcntl_signal(SIGINT, function (): void {
            $this->shouldExit = true;
        });
    }

    /**
     * Dispatch any pending signal callbacks.
     *
     * @param bool $hasPcntl Whether the pcntl extension is available.
     */
    private function dispatchSignals(bool $hasPcntl): void
    {
        if (!$hasPcntl) {
            return;
        }

        pcntl_signal_dispatch();
    }

    /**
     * Normalize the watched file pattern.
     *
     * @param mixed $prefix The raw option value.
     * @return string The file pattern to watch.
     */
    private function normalizePrefix(mixed $prefix): string
    {
        if (!is_string($prefix)) {
            return '*.php';
        }

        return $prefix;
    }

    /**
     * Builds the index of view files with their timestamps.
     *
     * @param string $prefix The file pattern to watch.
     * @return array<string, int> Map of view file paths to their last modification timestamps.
     */
    private function scan(string $prefix): array
    {
        return $this->buildIndexes($this->findFiles($this->viewPath, $prefix));
    }

    /**
     * Builds an index from the given file list, skipping unreadable files.
     *
     * @param array<int, string> $files Absolute file paths to index.
     * @return array<string, int> Map of view file paths to their last modification timestamps.
     */
    private function buildIndexes(array $files): array
    {
        $indexes = [];

        array_walk($files, function (string $file) use (&$indexes): void {
            $time = $this->modifiedTime($file);

            if (null !== $time) {
                $indexes[$file] = $time;
            }
        });

        return $indexes;
    }

    /**
     * Return the modification time of a regular file.
     *
     * @param string $file Absolute file path.
     * @return int|null The timestamp, or null when the file is missing or unreadable.
     */
    private function modifiedTime(string $file): ?int
    {
        if (!is_file($file)) {
            return null;
        }

        return $this->fileTime($file);
    }

    /**
     * Read the modification time of a file, tolerating stat failures.
     *
     * @param string $file Absolute file path.
     * @return int|null The timestamp, or null when the file cannot be stat'ed.
     */
    private function fileTime(string $file): ?int
    {
        $time = @filemtime($file);

        return false === $time ? null : $time;
    }

    /**
     * Pre-compiles all indexed views at startup.
     *
     * @param Templator $templator The templator instance to compile with.
     */
    private function precompile(Templator $templator): void
    {
        $start = microtime(true);
        $files = array_keys($this->indexes);

        array_walk($files, function (string $file) use ($templator): void {
            $this->compileAndTrack($templator, $file, false);
        });

        $elapsed = round((microtime(true) - $start) * 1000, 2);
        $this->io->text(sprintf(
            '<fg=yellow;options=bold>PRE-COMPILE</> %s <comment>%s ms</comment>',
            str_repeat('.', 50),
            $elapsed
        ));
    }

    /**
     * Compile a view and track its dependencies.
     *
     * @param Templator $templator The templator instance to compile with.
     * @param string    $file      Absolute path of the view file.
     * @param bool      $announce  Whether to print the compilation time.
     */
    private function compileAndTrack(Templator $templator, string $file, bool $announce): void
    {
        $dependencies = $this->compileFile($templator, $file, $announce);

        if (null !== $dependencies) {
            $this->track($file, $dependencies);
        }
    }

    /**
     * Compile a single view file and return its dependency map.
     *
     * @param Templator $templator The templator instance to compile with.
     * @param string    $filePath  Absolute path of the view file.
     * @param bool      $announce  Whether to print the compilation time.
     * @return array<string, true>|null Map of dependent file paths, or null on failure.
     */
    private function compileFile(Templator $templator, string $filePath, bool $announce): ?array
    {
        $start = microtime(true);
        $filename = Str::replace($filePath, $this->viewPath, '');

        try {
            $templator->compile($filename);
        } catch (Throwable $e) {
            $this->io->error("Error compiling {$filename}: " . $e->getMessage());
            return null;
        }

        if ($announce) {
            $this->announce($filename, $start);
        }

        $dependencies = $this->normalizeDependencies($templator->getDependency($filePath));
        $templator->clearDependencies();

        return $dependencies;
    }

    /**
     * Normalize dependency paths to the current directory separator.
     *
     * @param array<string, int> $dependencies Map of dependency paths to their depth.
     * @return array<string, true> Normalized dependency paths.
     */
    private function normalizeDependencies(array $dependencies): array
    {
        $paths = array_map(
            static fn (string $path): string => str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path),
            array_keys($dependencies)
        );

        return array_fill_keys($paths, true);
    }

    /**
     * Print the compilation time of a view.
     *
     * @param string $filename Relative view file name.
     * @param float  $start    Compilation start time.
     */
    private function announce(string $filename, float $start): void
    {
        $elapsed = round((microtime(true) - $start) * 1000, 2);
        $dots = str_repeat('.', max(2, $this->width - strlen($filename) - 10));

        $this->io->text(sprintf(
            ' <info>%s</info> <fg=gray>%s</> <comment>%s ms</comment>',
            $filename,
            $dots,
            $elapsed
        ));
    }

    /**
     * Track a view and its dependencies.
     *
     * @param string               $parent       Absolute path of the parent view.
     * @param array<string, true> $dependencies Normalized dependency paths.
     */
    private function track(string $parent, array $dependencies): void
    {
        $this->forget($parent);
        $this->dependencies[$parent] = $dependencies;
        $paths = array_keys($dependencies);

        array_walk($paths, function (string $dependency) use ($parent): void {
            $this->dependents[$dependency][$parent] = true;
        });
    }

    /**
     * Drop every dependency recorded for a view.
     *
     * @param string $parent Absolute path of the parent view.
     */
    private function forget(string $parent): void
    {
        $paths = array_keys($this->dependencies[$parent] ?? []);

        array_walk($paths, function (string $dependency) use ($parent): void {
            unset($this->dependents[$dependency][$parent]);
        });

        unset($this->dependencies[$parent]);
    }

    /**
     * Run a single watch cycle.
     *
     * @param Templator $templator The templator instance to compile with.
     * @param string    $prefix    The file pattern to watch.
     */
    private function tick(Templator $templator, string $prefix): void
    {
        $this->compileChanged($templator);
        $this->refreshIndexes($templator, $prefix);
    }

    /**
     * Recompile every indexed view whose timestamp changed.
     *
     * @param Templator $templator The templator instance to compile with.
     */
    private function compileChanged(Templator $templator): void
    {
        $indexes = $this->indexes;

        array_walk($indexes, function (int $time, string $file) use ($templator): void {
            $this->compileIfChanged($templator, $file, $time);
        });
    }

    /**
     * Recompile a view when its file changed on disk.
     *
     * @param Templator $templator The templator instance to compile with.
     * @param string    $file      Absolute path of the view file.
     * @param int       $time      Last known modification time.
     */
    private function compileIfChanged(Templator $templator, string $file, int $time): void
    {
        clearstatcache(true, $file);
        $now = $this->modifiedTime($file);

        if (null === $now) {
            $this->forget($file);
            unset($this->indexes[$file]);
            return;
        }

        if ($now <= $time) {
            return;
        }

        $this->indexes[$file] = $now;
        $this->refresh($templator, $file);
    }

    /**
     * Compile a changed view and every view that depends on it.
     *
     * @param Templator $templator The templator instance to compile with.
     * @param string    $file      Absolute path of the changed view file.
     */
    private function refresh(Templator $templator, string $file): void
    {
        $dependencies = $this->compileFile($templator, $file, true);

        if (null === $dependencies) {
            return;
        }

        $this->track($file, $dependencies);
        $this->compileDependents($templator, $file);
    }

    /**
     * Recompile every view that depends on the given one.
     *
     * @param Templator $templator The templator instance to compile with.
     * @param string    $file      Absolute path of the changed view file.
     */
    private function compileDependents(Templator $templator, string $file): void
    {
        $dependents = $this->dependents[$file] ?? [];
        $parents = array_keys($dependents);

        array_walk($parents, function (string $parent) use ($templator): void {
            $this->recompileDependent($templator, $parent);
        });
    }

    /**
     * Recompile a view that depends on a changed one.
     *
     * @param Templator $templator The templator instance to compile with.
     * @param string    $parent    Absolute path of the dependent view.
     */
    private function recompileDependent(Templator $templator, string $parent): void
    {
        if (null === $this->modifiedTime($parent)) {
            $this->forget($parent);
            unset($this->indexes[$parent]);
            return;
        }

        $dependencies = $this->compileFile($templator, $parent, true);

        if (null !== $dependencies) {
            $this->track($parent, $dependencies);
        }
    }

    /**
     * Pick up views added to or removed from the watched directory.
     *
     * @param Templator $templator The templator instance to compile with.
     * @param string    $prefix    The file pattern to watch.
     */
    private function refreshIndexes(Templator $templator, string $prefix): void
    {
        $current = $this->scan($prefix);

        $added = array_diff_key($current, $this->indexes);
        $removed = array_diff_key($this->indexes, $current);
        $files = array_keys($removed);

        array_walk($added, function (int $time, string $file) use ($templator): void {
            $this->indexes[$file] = $time;
            $this->compileAndTrack($templator, $file, true);
        });

        array_walk($files, function (string $file): void {
            $this->forget($file);
            unset($this->indexes[$file]);
        });
    }
}
