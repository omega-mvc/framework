<?php

declare(strict_types=1);

namespace Omega\Console\Commands;

use Exception;
use Omega\Cache\CacheManager;
use Omega\Cache\Exceptions\UnknownStorageException;
use Omega\Console\AbstractCommand;
use Omega\Console\Attribute\AsCommand;
use Omega\Container\Exceptions\BindingResolutionException;
use Omega\Container\Exceptions\CircularAliasException;
use Omega\Container\Exceptions\EntryNotFoundException;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use ReflectionException;
use Symfony\Component\Console\Input\InputOption;

use function array_filter;
use function array_values;
use function array_walk;
use function is_array;
use function is_string;
use function method_exists;

#[AsCommand(
    name: 'cache:clear',
    description: 'Clear the application cache. Without options, clears the default cache driver',
    options: [
        'all'     => ['a', InputOption::VALUE_NONE, 'Clear all registered cache drivers'],
        'drivers' => ['d', InputOption::VALUE_IS_ARRAY | InputOption::VALUE_OPTIONAL, 'Clear specific driver name(s)']
    ]
)]
final class CacheClearCommand extends AbstractCommand
{
    /**
     * {@inheritdoc}
     *
     * @throws BindingResolutionException
     * @throws CircularAliasException
     * @throws ContainerExceptionInterface
     * @throws EntryNotFoundException
     * @throws NotFoundExceptionInterface
     * @throws ReflectionException
     * @throws UnknownStorageException
     */
    public function __invoke(): int
    {
        if (!$this->app->has('cache')) {
            $this->io->error('Cache is not set yet.');
            return self::FAILURE;
        }

        /** @var CacheManager $cache */
        $cache = $this->app->get('cache');
        $clearAll = (bool) $this->getOption('all');
        $specificDrivers = $this->getOption('drivers');

        $this->warnOnOverride($clearAll, $specificDrivers);

        $driversToClear = $this->driversToClear($cache, $clearAll, $specificDrivers);

        if ([] === $driversToClear) {
            return $this->clearDefaultDriver($cache);
        }

        return $this->clearDrivers($cache, $driversToClear);
    }

    /**
     * Warns when both the all and drivers options are supplied.
     *
     * @param mixed $specificDrivers The raw drivers option value.
     */
    private function warnOnOverride(bool $clearAll, mixed $specificDrivers): void
    {
        if (!$clearAll) {
            return;
        }

        if (empty($specificDrivers)) {
            return;
        }

        $this->io->warning("'--all' overrides '--drivers': clearing all registered drivers.");
    }

    /**
     * Resolves the list of driver names that must be cleared.
     *
     * @param mixed $specificDrivers The raw drivers option value.
     * @return list<string> The driver names to clear.
     */
    private function driversToClear(CacheManager $cache, bool $clearAll, mixed $specificDrivers): array
    {
        if ($clearAll) {
            return $cache->getDriverNames();
        }

        if (!is_array($specificDrivers)) {
            return [];
        }

        return array_values(array_filter(
            $specificDrivers,
            static fn (mixed $driver): bool => is_string($driver) && '' !== $driver
        ));
    }

    /**
     * Clears the default cache driver and reports which cache was emptied.
     *
     * @param CacheManager $cache The cache manager instance.
     * @return int The command exit code.
     */
    private function clearDefaultDriver(CacheManager $cache): int
    {
        $driverName = $cache->getDefaultDriverName();

        try {
            $cleared = $cache->getDriver()->clear();
        } catch (Exception $e) {
            $this->io->error("Failed to clear '{$driverName}' driver: " . $e->getMessage());

            return self::FAILURE;
        }

        if (false === $cleared) {
            $this->io->error("Failed to clear '{$driverName}' driver.");

            return self::FAILURE;
        }

        $this->io->info("Cleared '{$driverName}' driver.");

        return self::SUCCESS;
    }

    /**
     * Clears the given cache drivers, reporting per-driver results.
     *
     * @param CacheManager $cache   The cache manager instance.
     * @param list<string> $drivers The driver names to clear.
     * @return int The command exit code.
     */
    private function clearDrivers(CacheManager $cache, array $drivers): int
    {
        $failed = false;

        array_walk($drivers, function (string $driverName) use ($cache, &$failed): void {
            if ($this->clearOneDriver($cache, $driverName)) {
                return;
            }

            $failed = true;
        });

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Clears a single named driver and reports the outcome.
     *
     * @return bool True when the driver was cleared or skipped, false on failure.
     */
    private function clearOneDriver(CacheManager $cache, string $driverName): bool
    {
        try {
            $driver = $cache->getDriver($driverName);

            if (!$this->isDriverSupported($driver)) {
                $this->io->warning("Skipping '{$driverName}' driver: not supported.");

                return true;
            }

            $cleared = $driver->clear();

            if (false === $cleared) {
                $this->io->error("Failed to clear '{$driverName}' driver.");

                return false;
            }

            $this->io->info("Cleared '{$driverName}' driver.");

            return true;
        } catch (Exception $e) {
            $this->io->error("Failed to clear '{$driverName}': " . $e->getMessage());

            return false;
        }
    }

    /**
     * Checks whether a driver exposes a working clear operation.
     *
     * @param object $driver The resolved cache driver.
     */
    private function isDriverSupported(object $driver): bool
    {
        if (!method_exists($driver, 'isSupported')) {
            return true;
        }

        return (bool) $driver->isSupported();
    }
}
