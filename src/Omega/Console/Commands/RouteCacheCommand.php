<?php

declare(strict_types=1);

namespace Omega\Console\Commands;

use Closure;
use Omega\Console\AbstractCommand;
use Omega\Console\Attribute\AsCommand;
use Omega\Router\Route;
use Omega\Router\Router;
use Omega\SerializableClosure\UnsignedSerializableClosure;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

use function array_map;
use function array_walk;
use function file_put_contents;
use function in_array;
use function is_array;
use function is_file;
use function is_string;
use function serialize;
use function var_export;

use const PHP_EOL;

#[AsCommand(
    name: 'route:cache',
    description: 'Create a route cache file for faster resolution',
    options: [
        'files' => [null, InputOption::VALUE_IS_ARRAY | InputOption::VALUE_OPTIONAL, 'Cache specific router files']
    ]
)]
class RouteCacheCommand extends AbstractCommand
{
    public function __invoke(): int
    {
        $io = $this->io;
        /** @var Router $router */
        $router = $this->app->make(Router::class);

        // Handle the --files option
        $files = $this->input->getOption('files');
        if (!is_array($files)) {
            $files = [];
        }

        if (!empty($files)) {
            $router->reset();

            $basePath = $this->app->get('path.base');
            if (!is_string($basePath)) {
                $io->error('The "path.base" binding must resolve to a string path.');
                return self::FAILURE;
            }

            if (!$this->requireRouteFiles($files, $basePath)) {
                return self::FAILURE;
            }
        }

        $routes = array_map(function (Route $route): array {
            return [
                'method'     => $route['method'],
                'uri'        => $this->routeValue($route, 'uri'),
                'expression' => $this->routeValue($route, 'expression'),
                'function'   => $this->serializeFunction($route['function']),
                'middleware' => $this->routeValue($route, 'middleware'),
                'name'       => $this->routeValue($route, 'name'),
                'patterns'   => $this->routeValue($route, 'patterns', []),
            ];
        }, $router->getRoutesRaw());

        if (empty($routes)) {
            $io->warning('No routes to cache.');
            return self::FAILURE;
        }

        $cachePath = $this->app->getApplicationCachePath() . 'route.php';
        $content = '<?php return ' . var_export($routes, true) . ';' . PHP_EOL;

        if (file_put_contents($cachePath, $content) !== false) {
            $io->info('Route cache file has been successfully created.');
            return self::SUCCESS;
        }

        $io->error('Failed to build route cache.');
        return self::FAILURE;
    }

    /**
     * @param array<mixed> $files
     */
    private function requireRouteFiles(array $files, string $basePath): bool
    {
        $requiredFiles = [];
        $success = true;

        array_walk($files, function (mixed $file) use ($basePath, &$requiredFiles, &$success): void {
            if (!is_string($file)) {
                return;
            }

            $path = $basePath . $file;

            if (!is_file($path)) {
                $this->io->error("Route file can't be loaded: '$file'");
                $success = false;
                return;
            }

            if (in_array($path, $requiredFiles, true)) {
                return;
            }

            if (!$this->loadRouteFile($path)) {
                $success = false;
                return;
            }

            $requiredFiles[] = $path;
        });

        return $success;
    }

    private function loadRouteFile(string $path): bool
    {
        try {
            require $path;
        } catch (Throwable $e) {
            $this->io->error('Failed to load route file: ' . $e->getMessage());
            return false;
        }

        return true;
    }

    private function routeValue(Route $route, string $key, mixed $default = null): mixed
    {
        if (!isset($route[$key])) {
            return $default;
        }

        return $route[$key];
    }

    private function serializeFunction(mixed $function): mixed
    {
        if ($function instanceof Closure) {
            return serialize(new UnsignedSerializableClosure($function));
        }

        return $function;
    }
}
