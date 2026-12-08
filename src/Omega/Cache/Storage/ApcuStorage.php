<?php

/**
 * Part of Omega - Cache Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

/** @noinspection PhpComposerExtensionStubsInspection */

declare(strict_types=1);

namespace Omega\Cache\Storage;

use Closure;
use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;
use Omega\Cache\AbstractCache;
use Omega\Cache\Exceptions\CacheConfigurationException;
use Psr\SimpleCache\InvalidArgumentException as PsrCacheInvalidArgumentException;

use function apcu_clear_cache;
use function apcu_delete;
use function apcu_enabled;
use function apcu_exists;
use function apcu_fetch;
use function apcu_inc;
use function apcu_key_info;
use function apcu_store;
use function array_key_exists;
use function array_map;
use function array_walk;
use function extension_loaded;
use function is_array;
use function is_float;
use function is_int;
use function iterator_to_array;

/**
 * APCu-backed cache storage implementation.
 *
 * Stores cache entries in the shared APCu memory segment, making them available
 * across requests handled by the same PHP process pool. Every key is prefixed
 * to namespace application entries, while APCu metadata supplies expiration
 * and modification timestamps.
 *
 * APCu must be installed and enabled; {@see self::isSupported()} reports whether
 * the current environment can use this driver.
 *
 * @category   Omega
 * @package    Cache
 * @subpackage Storage
 * @link       https://omega-mvc.github.io
 * @author     Adriano Giovannini <agisoftt@gmail.com>
 * @copyright  Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version    2.0.0
 */
class ApcuStorage extends AbstractCache
{
    /** @var string Prefix applied to every cache key to namespace entries. */
    private string $prefix = '';

    /**
     * Create a new APCu cache storage instance.
     *
     * @param array{ttl?: int|DateInterval, prefix?: string} $options Configuration options for the storage.
     * @return void
     * @throws CacheConfigurationException If the required "prefix" option is missing or empty.
     */
    public function __construct(array $options)
    {
        parent::__construct($options['ttl'] ?? 3600);

        if (empty($options['prefix'])) {
            throw new CacheConfigurationException();
        }

        $this->prefix = (string) $options['prefix'];
    }

    /**
     * {@inheritdoc}
     */
    public static function isSupported(): bool
    {
        return extension_loaded('apcu') && apcu_enabled();
    }

    /**
     * {@inheritdoc}
     *
     * @throws PsrCacheInvalidArgumentException if the argument passed at the cache is invalid.
     */
    public function getInfo(string $key): array
    {
        $info = apcu_key_info($this->prefix . $key);

        if (null === $info) {
            return [];
        }

        $ttl          = $info['ttl'] ?? 0;
        $creationTime = $info['creation_time'] ?? 0;
        $mtime        = $info['mtime'] ?? 0;

        if (!is_int($ttl) || !is_int($creationTime) || (!is_int($mtime) && !is_float($mtime))) {
            return []; // @codeCoverageIgnore
        }

        return [
            'value'     => $this->get($key),
            'timestamp' => $ttl > 0 ? $creationTime + $ttl : 0,
            'mtime'     => (float) $mtime,
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $success = false;
        $value   = apcu_fetch($this->prefix . $key, $success);

        return $success ? $value : $default;
    }

    /**
     * {@inheritdoc}
     */
    public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool
    {
        return apcu_store($this->prefix . $key, $value, $this->calculateTTL($ttl));
    }

    /**
     * {@inheritdoc}
     */
    public function delete(string $key): bool
    {
        return apcu_delete($this->prefix . $key);
    }

    /**
     * {@inheritdoc}
     */
    public function clear(): bool
    {
        return apcu_clear_cache();
    }

    /**
     * {@inheritdoc}
     */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $keys   = is_array($keys) ? $keys : iterator_to_array($keys);
        $prefix = $this->prefix;

        $prefixedKeys = array_map(
            static fn (string $key): string => $prefix . $key,
            $keys
        );

        $values = apcu_fetch($prefixedKeys);

        if (false === is_array($values)) {
            $values = []; // @codeCoverageIgnore
        }

        $result = [];

        array_walk($keys, static function (string $key) use (&$result, $prefix, $values, $default): void {
            $prefixedKey = $prefix . $key;
            $result[$key] = array_key_exists($prefixedKey, $values) ? $values[$prefixedKey] : $default;
        });

        return $result;
    }

    /**
     * {@inheritdoc}
     *
     * @param iterable<string, mixed> $values The set of key-value pairs to cache.
     * @return bool teturn true on success and false on failure.
     */
    public function setMultiple(iterable $values, int|DateInterval|null $ttl = null): bool
    {
        $prefixedValues = [];
        foreach ($values as $key => $value) {
            $prefixedValues[$this->prefix . $key] = $value;
        }

        $result = apcu_store($prefixedValues, null, $this->calculateTTL($ttl));

        return empty($result);
    }

    /**
     * {@inheritdoc}
     */
    public function deleteMultiple(iterable $keys): bool
    {
        $prefixedKeys = [];
        foreach ($keys as $key) {
            $prefixedKeys[] = $this->prefix . $key;
        }

        $result = apcu_delete($prefixedKeys);

        return empty($result);
    }

    /**
     * {@inheritdoc}
     */
    public function has(string $key): bool
    {
        return apcu_exists($this->prefix . $key);
    }

    /**
     * {@inheritdoc}
     *
     * @throws InvalidArgumentException If the stored value is not an integer.
     * @throws PsrCacheInvalidArgumentException if the argument passed at the cache is invalid.
     */
    public function increment(string $key, int $value): int
    {
        if ($this->has($key) && false === is_int($this->get($key))) {
            throw new InvalidArgumentException('Value increment must be integer.');
        }

        $result = apcu_inc($this->prefix . $key, $value, $success);

        if (false === $result) {
            $this->set($key, $value, 0); // @codeCoverageIgnore

            return $value; // @codeCoverageIgnore
        }

        return $result;
    }

    /**
     * {@inheritdoc}
     *
     * @throws PsrCacheInvalidArgumentException if the argument passed at the cache is invalid.
     */
    public function decrement(string $key, int $value): int
    {
        return $this->increment($key, $value * -1);
    }

    /**
     * {@inheritdoc}
     *
     * @throws PsrCacheInvalidArgumentException if the argument passed at the cache is invalid.
     */
    public function remember(string $key, Closure $callback, int|DateInterval|null $ttl): mixed
    {
        $value = $this->get($key);

        if (null !== $value) {
            return $value;
        }

        $this->set($key, $value = $callback(), $ttl);

        return $value;
    }

    /**
     * Convert a TTL expressed as seconds or a DateInterval into seconds.
     *
     * A null TTL falls back to the configured default TTL.
     *
     * @param int|DateInterval|null $ttl The TTL to convert.
     * @return int The TTL in seconds.
     */
    private function calculateTTL(int|DateInterval|null $ttl): int
    {
        if (null === $ttl) {
            $ttl = $this->defaultTTL;
        }

        if ($ttl instanceof DateInterval) {
            $now = new DateTimeImmutable();

            return $now->add($ttl)->getTimestamp() - $now->getTimestamp();
        }

        return $ttl;
    }
}
