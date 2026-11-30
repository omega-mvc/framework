<?php

/**
 * Part of Omega - Console Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

declare(strict_types=1);

namespace Omega\Console;

use Exception;
use Omega\Application\ApplicationInterface;
use Omega\Console\Attribute\AsCommand;
use Omega\Container\Exceptions\BindingResolutionException;
use Omega\Console\Traits\InteractWithFilesystemTrait;
use Omega\Container\Exceptions\CircularAliasException;
use Omega\Container\Exceptions\EntryNotFoundException;
use Omega\Application\Bootstrapper\BootProviders;
use Omega\Config\Bootstrapper\ConfigBootstrapper;
use Omega\Facade\Bootstrapper\FacadeBootstrapper;
use Omega\Application\Bootstrapper\RegisterProviders;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use ReflectionClass;
use ReflectionException;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArgvInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Console\Output\OutputInterface;

use function array_walk;
use function basename;
use function class_exists;
use function file_exists;
use function getenv;
use function is_array;
use function is_dir;
use function is_string;
use function Omega\Application\slash;
use function preg_match;
use function putenv;

/**
 * Console application entry point for Omega.
 *
 * This class acts as a bridge between the Omega application container
 * and the Symfony Console component. It is responsible for bootstrapping
 * the application, resolving configured commands, and delegating execution
 * to the Symfony console runtime.
 *
 * The console lifecycle is:
 * 1. Bootstrap the application (providers, config, etc.)
 * 2. Resolve command classes from configuration
 * 3. Register commands into Symfony Console
 * 4. Execute the console application
 *
 * This implementation keeps Omega decoupled from the console engine,
 * allowing Symfony Console to handle input parsing, command resolution,
 * and execution flow.
 *
 * @category  Omega
 * @package   Console
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */
class ConsoleApplication
{
    use InteractWithFilesystemTrait;

    /** @var array<int, class-string> The list of bootstrapper classes to run during initialization. */
    protected array $bootstrappers = [
        ConfigBootstrapper::class,
        FacadeBootstrapper::class,
        RegisterProviders::class,
        BootProviders::class,
    ];

    /**
     * Create a new Console instance.
     *
     * @param ApplicationInterface $app The application container.
     * @return void
     */
    public function __construct(protected ApplicationInterface $app)
    {
    }

    /**
     * Handle a console request.
     *
     * This method bootstraps the application (if not already bootstrapped),
     * prepares input and output instances, registers all configured commands,
     * and delegates execution to the Symfony Console application.
     *
     * @param list<string>|InputInterface|null      $input  Raw CLI arguments or a pre-built input instance.
     * @param OutputInterface|null                  $output Output instance; defaults to ConsoleOutput if null.
     * @return int Exit status code returned by the console application.
     * @throws BindingResolutionException If a container binding cannot be resolved.
     * @throws CircularAliasException If a circular alias is detected in the container.
     * @throws ContainerExceptionInterface For generic container-related errors.
     * @throws EntryNotFoundException If a required container entry is missing.
     * @throws Exception For any generic runtime error.
     * @throws ReflectionException If a class cannot be reflected during resolution.
     */
    public function handle(array|InputInterface|null $input = null, OutputInterface|null $output = null): int
    {
        $this->bootstrap();

        $input  = is_array($input) ? new ArgvInput($input) : ($input ?? new ArgvInput());
        $output = $output ?? new ConsoleOutput();

        if (1 !== preg_match('/bash|zsh|fish/', (string) getenv('SHELL'))) {
            putenv('SHELL=/bin/bash');
        }

        $omega = $this->createConsole();

        $this->configureCommandLoader($omega);

        return $omega->run($input, $output);
    }

    /**
     * Create the branded Symfony console application.
     *
     * Extracted into its own factory so tests can disable the automatic exit
     * performed by Symfony Console when the run completes.
     *
     * @return ConsoleBranding The console application ready to be executed.
     */
    protected function createConsole(): ConsoleBranding
    {
        return new ConsoleBranding(
            $this->app,
            $this->app->getName() . ' Framework:',
            $this->app->getVersion()
        );
    }

    /**
     * Bootstrap the application if it has not already been bootstrapped.
     *
     * Executes the configured bootstrappers, which typically register
     * configuration, facades, and service providers into the container.
     *
     * @return void
     */
    protected function bootstrap(): void
    {
        if (!$this->app->bootstrapped) {
            $this->app->bootstrapWith($this->bootstrappers);
        }
    }

    /**
     * Configure the Symfony Console command loader.
     *
     * Retrieves the command map from the configuration repository and assigns
     * an OmegaCommandLoader to the Symfony Console instance. This enables
     * lazy command resolution through the Omega container.
     *
     * Expected configuration format:
     *
     * [
     *     'route:list' => RouteCommand::class,
     *     'cache:clear' => CacheClearCommand::class,
     * ]
     *
     * @param Application $console The Symfony Console application instance.
     * @return void
     * @throws BindingResolutionException If a container binding cannot be resolved.
     * @throws CircularAliasException If a circular alias is detected.
     * @throws ContainerExceptionInterface For generic container errors.
     * @throws EntryNotFoundException If a required container entry is missing.
     * @throws ReflectionException If a class cannot be reflected.
     */
    protected function configureCommandLoader(Application $console): void
    {
        $cacheFile = $this->app->getApplicationCachePath() . 'commands.php';

        $merged = file_exists($cacheFile)
            ? $this->loadCachedCommands($cacheFile)
            : $this->discoverCommands();

        $console->setCommandLoader(new CommandLoader($this->app, $merged));
    }

    /**
     * Load the command map from a cached PHP file.
     *
     * The cache file must return an array mapping command names to
     * command class names. Invalid entries are skipped.
     *
     * @param string $cacheFile Path to the cached command map.
     * @return array<string, class-string<Command>> Validated command name to class map.
     */
    protected function loadCachedCommands(string $cacheFile): array
    {
        $cached = require $cacheFile;

        if (!is_array($cached)) {
            return [];
        }

        /** @var array<string, class-string<Command>> $commands */
        $commands = [];

        array_walk(
            $cached,
            static function (mixed $class, int|string $name) use (&$commands): void {
                if (!is_string($name)) {
                    return;
                }
                if (!is_string($class)) {
                    return;
                }
                if (!is_a($class, Command::class, true)) {
                    return;
                }
                $commands[$name] = $class;
            }
        );

        return $commands;
    }

    /**
     * Discovers all available console commands by scanning configured directories.
     *
     * Iterates through predefined command paths, reflects each class, and extracts
     * metadata from the AsCommand attribute to build a command name to class map.
     *
     * @return array<string, class-string<Command>> Discovered command name to class map
     * @throws BindingResolutionException If a container binding cannot be resolved.
     * @throws CircularAliasException If a circular alias is detected.
     * @throws ContainerExceptionInterface For generic container errors.
     * @throws EntryNotFoundException If a required container entry is missing.
     * @throws NotFoundExceptionInterface If the 'path.command' entry is not found in the container.
     * @throws ReflectionException If a class cannot be reflected.
     */
    public function discoverCommands(): array
    {
        $commandPaths = [
            'Omega\\Console\\Commands\\' => __DIR__ . slash('/Commands'),
        ];

        $appCommandPath = $this->app->get('path.command');

        if (is_string($appCommandPath)) {
            $commandPaths['App\\Console\\Commands\\'] = $appCommandPath;
        }

        /** @var array<string, class-string<Command>> $commands */
        $commands = [];

        array_walk(
            $commandPaths,
            function (string $path, string $namespace) use (&$commands): void {
                $this->discoverCommandsInPath($path, $namespace, $commands);
            }
        );

        return $commands;
    }

    /**
     * Discover command classes inside a single directory.
     *
     * @param string                                  $path      Directory to scan
     * @param string                                  $namespace Namespace prefix of the classes
     * @param array<string, class-string<Command>>    $commands  Command map being built
     * @return void
     */
    private function discoverCommandsInPath(string $path, string $namespace, array &$commands): void
    {
        if (!is_dir($path)) {
            return;
        }

        $files = $this->findFiles($path, '*Command.php');

        array_walk(
            $files,
            function (string $file) use ($namespace, &$commands): void {
                $this->discoverCommandFile($file, $namespace, $commands);
            }
        );
    }

    /**
     * Register a single discovered command file, including its aliases.
     *
     * @param string                                  $file      Candidate command file
     * @param string                                  $namespace Namespace prefix of the class
     * @param array<string, class-string<Command>>    $commands  Command map being built
     * @return void
     */
    private function discoverCommandFile(string $file, string $namespace, array &$commands): void
    {
        $className = $namespace . basename($file, '.php');

        if (!class_exists($className)) {
            return;
        }

        if (!is_a($className, Command::class, true)) {
            return;
        }

        $attribute = (new ReflectionClass($className))->getAttributes(AsCommand::class)[0] ?? null;

        if (!$attribute) {
            return;
        }

        $instance = $attribute->newInstance();
        $commands[$instance->name] = $className;

        array_walk(
            $instance->aliases,
            static function (string $alias) use ($className, &$commands): void {
                $commands[$alias] = $className;
            }
        );
    }
}
