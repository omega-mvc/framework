<?php

/**
 * Part of Omega - Application Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

declare(strict_types=1);

namespace Omega\Application;

use Exception;
use LogicException;
use Omega\Config\ConfigRepository;
use Omega\Container\AbstractServiceProvider;
use Omega\Container\Container;
use Omega\Container\Exceptions\BindingResolutionException;
use Omega\Container\Exceptions\CircularAliasException;
use Omega\Container\Exceptions\EntryNotFoundException;
use Omega\Router\Router;
use Omega\Facade\AbstractFacade;
use Omega\Router\RouteServiceProvider;
use Omega\View\Templator;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use ReflectionException;

use function array_filter;
use function array_map;
use function array_walk;
use function count;
use function in_array;
use function is_bool;
use function is_string;
use function rtrim;
use function str_replace;

use const DIRECTORY_SEPARATOR;

/**
 * Core application container.
 *
 * Manages configuration, service providers, bootstrapping,
 *
 * @category  Omega
 * @package   Application
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */
abstract class AbstractApplication extends Container implements ApplicationInterface
{
    /** @var Application|null Currently active Application runtime instance. */
    protected static ?Application $app = null;

    /** @var string Absolute base path of the application root directory. */
    protected string $basePath;

    /** @var class-string<AbstractServiceProvider>[] Service providers that have completed the boot phase. */
    protected array $bootedProviders = [];

    /** @var class-string<AbstractServiceProvider>[] Service providers that have been registered. */
    protected array $loadedProviders = [];

    /** @var bool Indicates whether the application has completed the boot phase. */
    public bool $isBooted = false { // phpcs:ignore
        get {
            return $this->isBooted; // phpcs:ignore
        }
    }

    /** @var bool Indicates whether the application bootstrap process has completed. */
    private bool $isBootstrapped = false;

    /** Indicates whether the application has finished bootstrapping. */
    public bool $bootstrapped { // phpcs:ignore
        get => $this->isBootstrapped; // phpcs:ignore
    }

    /** @var callable[] Callbacks executed when the application is terminating. */
    private array $terminateCallback = [];

    /** @var callable[] Callbacks executed before service providers are booted. */
    protected array $bootingCallbacks = [];

    /** @var callable[] Callbacks executed after all service providers are booted. */
    protected array $bootedCallbacks = [];

    /** @var array<int, class-string<AbstractServiceProvider>> Registered service provider class names. */
    protected array $providers = [];

    /**
     * Application constructor.
     *
     * @param string|null $basePath Base application path.
     * @return void
     * @throws BindingResolutionException
     * @throws CircularAliasException
     * @throws Exception
     */
    public function __construct(?string $basePath = null)
    {
        parent::__construct();

        $this->basePath = str_replace('/', DIRECTORY_SEPARATOR, $basePath ?? '');

        $this->set('path.base', $this->basePath . DIRECTORY_SEPARATOR);

        $this->setConfigPath();

        $this->setBaseBinding();

        $this->registerAlias();

        $definitions = $this->setDefinitions();

        array_walk(
            $definitions,
            fn (mixed $value, string $key) => $this->set($key, $value)
        );
    }

    /**
     * Get instance Application container.
     *
     * @return Application|null Return instance Application container.
     */
    public static function getInstance(): ?Application
    {
        return Application::$app;
    }

    /**
     * Register the base application bindings and finalize application identity.
     *
     * This method is the **single point of truth** where the Application instance
     * becomes globally available and fully integrated with the container.
     *
     * Responsibilities:
     * - Defines this instance as the active Application runtime.
     * - Retires and flushes any previously active instance so that constructing
     *   a new Application in the same process is always safe (e.g. the test
     *   suite boots a fresh application per test).
     * - Registers core container bindings (app, Application::class, Container::class).
     * - Initializes framework-level services that depend on a stable Application instance.
     *
     * Contract:
     * - MUST be called exactly once during application construction.
     * - MUST be executed before any service providers, helpers, or container lookups
     *   that rely on the Application instance.
     * - After this method executes, the Application instance is considered
     *   globally addressable and safe to use.
     *
     * Rationale:
     * The framework relies on a globally accessible Application reference for
     * container resolution, helpers, service providers, and testing utilities.
     * Assigning the instance here guarantees a deterministic initialization order.
     * Any previous instance is flushed first, so application construction is
     * idempotent within a single process and never fails depending on execution
     * order (previously an assert required the singleton to be null, which made
     * order-dependent state leaks between tests fatal).
     *
     * @return void
     * @throws CircularAliasException Thrown when alias resolution loops recursively.
     */
    protected function setBaseBinding(): void
    {
        // The Application instance must be globally available before any container
        // bindings, helpers, or service providers are resolved.
        if (!$this instanceof Application) {
            throw new LogicException('The application instance must be a concrete Application.');
        }

        Application::$app?->flush();

        Application::$app = $this;

        $this->set('app', $this);
        $this->set(ApplicationInterface::class, $this);

        $this->set(
            ApplicationManifest::class,
            fn () => new ApplicationManifest(
                $this->basePath,
                $this->getApplicationCachePath()
            )
        );
    }

    /**
     * {@inheritdoc}
     *
     * @throws BindingResolutionException Thrown when resolving a binding fails.
     * @throws CircularAliasException Thrown when alias resolution loops recursively.
     * @throws ContainerExceptionInterface Thrown on general container errors, e.g., service not retrievable.
     * @throws EntryNotFoundException Thrown when no entry exists for the identifier.
     * @throws ReflectionException Thrown when the requested class or interface cannot be reflected.
     */
    public function bootstrapWith(array $bootstrappers): void
    {
        $this->isBootstrapped = true;

        array_walk(
            $bootstrappers,
            function (mixed $bootstrapper): void {
                $instance = $this->make($bootstrapper);

                if (!is_object($instance) || !method_exists($instance, 'bootstrap')) {
                    return;
                }

                $instance->bootstrap($this);
            }
        );
    }

    /**
     * {@inheritdoc}
     *
     * @throws BindingResolutionException Thrown when resolving a binding fails.
     * @throws ContainerExceptionInterface Thrown on general container errors, e.g., service not retrievable.
     * @throws EntryNotFoundException Thrown when no entry exists for the identifier.
     * @throws ReflectionException Thrown when the requested class or interface cannot be reflected.
     */
    public function bootProvider(): void
    {
        if ($this->isBooted) {
            return;
        }

        $this->callBootCallbacks($this->bootingCallbacks);

        $providers = array_filter(
            $this->getCoreProviders(),
            fn (string $provider) => ! in_array($provider, $this->bootedProviders, true)
        );

        array_walk($providers, function (string $provider) {
            $this->call([$provider, 'boot']);
            $this->bootedProviders[] = $provider;
        });

        $this->callBootCallbacks($this->bootedCallbacks);

        $this->isBooted = true;
    }

    /**
     * {@inheritdoc}
     *
     * @throws BindingResolutionException Thrown when resolving a binding fails.
     * @throws ContainerExceptionInterface Thrown on general container errors, e.g., service not retrievable.
     * @throws EntryNotFoundException Thrown when no entry exists for the identifier.
     * @throws ReflectionException Thrown when the requested class or interface cannot be reflected.
     */
    public function callBootCallbacks(array $bootCallBacks): void
    {
        $index = 0;

        while ($index < count($bootCallBacks)) {
            $this->call($bootCallBacks[$index]);

            $index++;
        }
    }

    /**
     * {@inheritdoc}
     */
    public function bootingCallback(callable $callback): void
    {
        $this->bootingCallbacks[] = $callback;
    }

    /**
     * {@inheritdoc}
     *
     * @throws BindingResolutionException Thrown when resolving a binding fails.
     * @throws ContainerExceptionInterface Thrown on general container errors, e.g., service not retrievable.
     * @throws EntryNotFoundException Thrown when no entry exists for the identifier.
     * @throws ReflectionException Thrown when the requested class or interface cannot be reflected.
     */
    public function bootedCallback(callable $callback): void
    {
        $this->bootedCallbacks[] = $callback;

        if ($this->isBooted) {
            $this->call($callback);
        }
    }

    /**
     * {@inheritdoc}
     */
    public function flush(): void
    {
        Application::$app = null;

        $this->providers         = [];
        $this->loadedProviders   = [];
        $this->bootedProviders   = [];
        $this->terminateCallback = [];
        $this->bootingCallbacks  = [];
        $this->bootedCallbacks   = [];

        Router::reset();

        AbstractFacade::flushInstance();

        parent::flush();
    }

    /**
     * {@inheritdoc}
     *
     * @param class-string<AbstractServiceProvider> $provider Service provider class name.
     * @return AbstractServiceProvider The registered service provider instance.
     */
    public function register(string $provider): AbstractServiceProvider
    {
        if (in_array($provider, $this->loadedProviders, true)) {
            return new $provider($this);
        }

        $instance = new $provider($this);

        $instance->register();

        $this->loadedProviders[] = $provider;

        if ($this->isBooted) {
            $instance->boot();
            $this->bootedProviders[] = $provider;
        }

        return $instance;
    }

    /**
     * Registers a callback to be executed when the application terminates.
     *
     * This method allows you to add one or more terminating callbacks that
     * will be called after the application finishes handling a request.
     *
     * @param callable $terminateCallback The callback to execute on termination.
     * @return $this Returns the application instance for method chaining.
     */
    public function registerTerminate(callable $terminateCallback): self
    {
        $this->terminateCallback[] = $terminateCallback;

        return $this;
    }

    /**
     * {@inheritdoc}
     *
     * @throws BindingResolutionException Thrown when resolving a binding fails.
     * @throws ContainerExceptionInterface Thrown on general container errors, e.g., service not retrievable.
     * @throws EntryNotFoundException Thrown when no entry exists for the identifier.
     * @throws ReflectionException Thrown when the requested class or interface cannot be reflected.
     */
    public function terminate(): void
    {
        $index = 0;

        while ($index < count($this->terminateCallback)) {
            $this->call($this->terminateCallback[$index]);

            $index++;
        }
    }

    /**
     * Reset all request-scoped state in preparation for the next request.
     *
     * Intended to be called at the end of every request in a persistent
     * worker (e.g. RoadRunner). It resets the terminate callbacks, clears
     * request-scoped container instances, resets static Router & Facade
     * state and clears the Templator's accumulated dependencies.
     *
     * Connection-level cleanup (log flush, dangling transaction rollback)
     * is handled by DatabaseManager::resetConnectionsForRequest().
     *
     * @return void
     * @throws BindingResolutionException Thrown when resolving a binding fails.
     * @throws CircularAliasException Thrown when alias resolution loops recursively.
     * @throws EntryNotFoundException Thrown when no entry exists for the identifier.
     * @throws ReflectionException Thrown when the requested class or interface cannot be reflected.
     */
    public function resetForRequest(): void
    {
        $this->terminateCallback = [];
        $this->bootingCallbacks  = [];
        $this->bootedCallbacks   = [];

        $this->resetRequestScope();

        Router::reset();

        AbstractFacade::flushInstance();

        if ($this->bound('view.instance')) {
            $templator = $this->get('view.instance');
            if ($templator instanceof Templator) {
                $templator->clearDependencies();
            }
        }

        $this->bootRoutes();
    }

    /**
     * (Re)register the application routes for the next request.
     *
     * In a persistent worker (e.g. RoadRunner) the static route table is
     * cleared by `Router::reset()` above, and `bootProvider()` will not run
     * again because `$isBooted` stays `true` for the lifetime of the worker.
     * This method therefore re-executes the route registration (via the
     * RouteServiceProvider) so the router is populated for every request.
     *
     * It is safe to call repeatedly: the web routes file uses `require`
     * (re-executes each time) while the cron schedule is loaded only once.
     *
     * @return void
     * @throws BindingResolutionException Thrown when resolving a binding fails.
     * @throws CircularAliasException Thrown when alias resolution loops recursively.
     * @throws EntryNotFoundException Thrown when no entry exists for the identifier.
     * @throws ReflectionException Thrown when the requested class or interface cannot be reflected.
     */
    protected function bootRoutes(): void
    {
        $provider = new RouteServiceProvider($this);
        $provider->registerWebRoutes();
    }

    /**
     * {@inheritdoc}
     *
     * @return array<int, class-string<AbstractServiceProvider>> Registered core service provider class names.
     */
    public function getCoreProviders(): array
    {
        return $this->providers;
    }

    /**
     * {@inheritdoc}
     *
     * @throws BindingResolutionException Thrown when resolving a binding fails.
     * @throws CircularAliasException Thrown when alias resolution loops recursively.
     * @throws ContainerExceptionInterface Thrown on general container errors, e.g., service not retrievable.
     * @throws EntryNotFoundException Thrown when no entry exists for the identifier.
     * @throws NotFoundExceptionInterface Thrown when no entry exists for the requested identifier.
     * @throws ReflectionException Thrown when the requested class or interface cannot be reflected.
     */
    public function getName(): string
    {
        if (!$this->bound('app.name')) {
            return '';
        }

        $name = $this->get('app.name');

        return is_string($name) ? $name : '';
    }

    /**
     * {@inheritdoc}
     *
     * @throws BindingResolutionException Thrown when resolving a binding fails.
     * @throws CircularAliasException Thrown when alias resolution loops recursively.
     * @throws ContainerExceptionInterface Thrown on general container errors, e.g., service not retrievable.
     * @throws EntryNotFoundException Thrown when no entry exists for the identifier.
     * @throws NotFoundExceptionInterface Thrown when no entry exists for the requested identifier.
     * @throws ReflectionException Thrown when the requested class or interface cannot be reflected.
     */
    public function getVersion(): string
    {
        if (!$this->bound('app.version')) {
            return '';
        }

        $version = $this->get('app.version');

        return is_string($version) ? $version : '';
    }

    /**
     * {@inheritdoc}
     */
    public function setDefinitions(): array
    {
        return [
            'boot.cache'              => $this->basePath . set_path('bootstrap.cache'),
            'path.app'                => $this->basePath . set_path('app'),
            'path.cache'              => $this->basePath . set_path('storage.app.cache'),
            'path.command'            => $this->basePath . set_path('app.Console.Commands'),
            'path.component'          => $this->basePath . set_path('resources.components'),
            'path.controller'         => $this->basePath . set_path('app.Http.Controllers'),
            'path.exception'          => $this->basePath . set_path('app.Exceptions'),
            'path.model'              => $this->basePath . set_path('app.Models'),
            'path.middleware'         => $this->basePath . set_path('app.Middlewares'),
            'path.provider'           => $this->basePath . set_path('app.Providers'),
            'path.view'               => $this->basePath . set_path('resources.views'),
            'path.storage'            => $this->basePath . set_path('storage'),
            'path.logs'               => $this->basePath . set_path('storage.logs'),
            'path.public'             => $this->basePath . set_path('public'),
            'path.migrations'         => $this->basePath . set_path('database.migrations'),
            'path.seeder'             => $this->basePath . set_path('database.seeders'),
            'path.compiled_view_path' => $this->basePath . set_path('storage.app.view'),
            'path.database'           => $this->basePath . set_path('database'),
            'paths.view'              => array_map(
                fn (string $p) => $this->basePath . $p,
                [set_path('resources.views')]
            ),
        ];
    }

    /**
     * {@inheritdoc}
     *
     * @param ConfigRepository<string, mixed> $configs The configuration repository to bind.
     * @throws CircularAliasException Thrown when alias resolution loops recursively.
     */
    public function loadConfig(ConfigRepository $configs): void
    {
        $this->set('config', fn (): ConfigRepository => $configs);

        $this->set('environment', $configs['environment']);
        $this->set('app.name', $configs['name']);
        $this->set('app.version', $configs['version']);
        $this->set('app.debug', $configs['debug']);
    }

    /**
     * {@inheritdoc}
     *
     * @throws CircularAliasException Thrown when alias resolution loops recursively.
     */
    public function setConfigPath(): void
    {
        $this->set('path.config', $this->basePath . set_path('config'));
    }

    /**
     * {@inheritdoc}
     */
    public function getApplicationCachePath(): string
    {
        $base = rtrim($this->basePath, "/\\");

        return $base . set_path('bootstrap.cache');
    }

    /**
     * {@inheritdoc}
     *
     * @throws BindingResolutionException Thrown when resolving a binding fails.
     * @throws CircularAliasException Thrown when alias resolution loops recursively.
     * @throws ContainerExceptionInterface Thrown on general container errors, e.g., service not retrievable.
     * @throws EntryNotFoundException Thrown when no entry exists for the identifier.
     * @throws ReflectionException Thrown when the requested class or interface cannot be reflected.
     */
    public function getEnvironment(): string
    {
        if (!$this->bound('environment')) {
            return '';
        }

        $environment = $this->get('environment');

        return is_string($environment) ? $environment : '';
    }

    /**
     * {@inheritdoc}
     *
     * @throws BindingResolutionException Thrown when resolving a binding fails.
     * @throws CircularAliasException Thrown when alias resolution loops recursively.
     * @throws ContainerExceptionInterface Thrown on general container errors, e.g., service not retrievable.
     * @throws EntryNotFoundException Thrown when no entry exists for the identifier.
     * @throws ReflectionException Thrown when the requested class or interface cannot be reflected.
     */
    public function isDebugMode(): bool
    {
        if (!$this->bound('app.debug')) {
            return false;
        }

        $debug = $this->get('app.debug');

        return is_bool($debug) ? $debug : false;
    }

    /**
     * {@inheritdoc}
     *
     * @throws BindingResolutionException Thrown when resolving a binding fails.
     * @throws CircularAliasException Thrown when alias resolution loops recursively.
     * @throws ContainerExceptionInterface Thrown on general container errors, e.g., service not retrievable.
     * @throws EntryNotFoundException Thrown when no entry exists for the identifier.
     * @throws ReflectionException Thrown when the requested class or interface cannot be reflected.
     */
    public function isProduction(): bool
    {
        return $this->getEnvironment() === 'prod';
    }

    /**
     * {@inheritdoc}
     *
     * @throws BindingResolutionException Thrown when resolving a binding fails.
     * @throws CircularAliasException Thrown when alias resolution loops recursively.
     * @throws ContainerExceptionInterface Thrown on general container errors, e.g., service not retrievable.
     * @throws EntryNotFoundException Thrown when no entry exists for the identifier.
     * @throws ReflectionException Thrown when the requested class or interface cannot be reflected.
     */
    public function isDev(): bool
    {
        return $this->getEnvironment() === 'dev';
    }
}
