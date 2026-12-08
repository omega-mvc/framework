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

declare(strict_types=1);

namespace Omega\Cache\Storage;

use Closure;
use DateInterval;
use DateTimeImmutable;
use InvalidArgumentException;
use Omega\Cache\AbstractCache;
use Omega\Redis\RedisInterface;
use Psr\SimpleCache\InvalidArgumentException as PsrCacheInvalidArgumentException;
use Redis;
use RedisException;

use function extension_loaded;
use function is_int;
use function is_string;
use function serialize;
use function unserialize;

/**
 * Redis-backed cache storage implementation.
 *
 * Stores cache entries in a Redis database through a {@see RedisInterface}
 * connection. Values are serialized before being written so arbitrary PHP
 * values can be cached, while TTLs are converted to whole seconds for Redis
 * expiration. The connection is injected to keep the storage testable and to
 * share the application's configured Redis connection.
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
class RedisStorage extends AbstractCache
{
    /**
     * Create a new Redis cache storage instance.
     *
     * @param array{ttl?: int|DateInterval} $options Configuration options for the storage.
     * @param RedisInterface $redis The Redis connection used for cache operations.
     * @return void
     */
    public function __construct(array $options, private readonly RedisInterface $redis)
    {
        parent::__construct($options['ttl'] ?? 3600);
    }

    /**
     * {@inheritdoc}
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->redis->get($key);

        if (false === $value) {
            return $default;
        }

        if (false === is_string($value)) {
            return $default;
        }

        return unserialize($value, ['allowed_classes' => false]);
    }

    /**
     * {@inheritdoc}
     */
    public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool
    {
        $serializedValue = serialize($value);
        $seconds         = $this->calculateTTLInSeconds($ttl);

        return $this->redis->set($key, $serializedValue, $seconds);
    }

    /**
     * {@inheritdoc}
     */
    public function delete(string $key): bool
    {
        return (bool) $this->redis->del($key);
    }

    /**
     * {@inheritdoc}
     */
    public function clear(): bool
    {
        return (bool) $this->redis->command('flushdb');
    }

    /**
     * {@inheritdoc}
     *
     * @throws PsrCacheInvalidArgumentException if the argument passed at the cache is invalid.
     */
    public function getMultiple(iterable $keys, mixed $default = null): iterable
    {
        $result = [];

        foreach ($keys as $key) {
            $result[$key] = $this->get($key, $default);
        }

        return $result;
    }

    /**
     * {@inheritdoc}
     *
     * @param iterable<string, mixed> $values The set of key-value pairs to cache.
     */
    public function setMultiple(iterable $values, int|DateInterval|null $ttl = null): bool
    {
        $success = true;

        foreach ($values as $key => $value) {
            $success = (static function (bool $result, bool $success): bool {
                return $result && $success;
            })($this->set($key, $value, $ttl), $success);
        }

        return $success;
    }

    /**
     * {@inheritdoc}
     *
     * @throws PsrCacheInvalidArgumentException if the argument passed at the cache is invalid.
     */
    public function deleteMultiple(iterable $keys): bool
    {
        $success = true;

        foreach ($keys as $key) {
            $success = (static function (bool $result, bool $success): bool {
                return $result && $success;
            })($this->delete($key), $success);
        }

        return $success;
    }

    /**
     * {@inheritdoc}
     */
    public function has(string $key): bool
    {
        return $this->redis->exists($key);
    }

    /**
     * {@inheritdoc}
     *
     * @throws InvalidArgumentException|PsrCacheInvalidArgumentException if the argument passed at the cache is invalid.
     */
    public function increment(string $key, int $value): int
    {
        if (false === $this->has($key)) {
            $this->set($key, $value, $this->defaultTTL);

            return $value;
        }

        $currentValue = $this->get($key);

        if (false === is_int($currentValue)) {
            throw new InvalidArgumentException('Value to increment must be an integer.');
        }

        $newValue = $currentValue + $value;

        $this->set($key, $newValue, $this->defaultTTL);

        return $newValue;
    }

    /**
     * {@inheritdoc}
     *
     * @throws PsrCacheInvalidArgumentException if the argument passed at the cache is invalid.
     */
    public function decrement(string $key, int $value): int
    {
        return $this->increment($key, -1 * $value);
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

        $value = $callback();
        $this->set($key, $value, $ttl);

        return $value;
    }

    /**
     * {@inheritdoc}
     */
    public static function isSupported(): bool
    {
        if (!extension_loaded('redis')) {
            return false;
        }

        try {
            $redis = new Redis();
            $redis->connect('127.0.0.1', 6379, 1.0);
            $result = $redis->ping();
            $redis->close();

            return $result === true || $result === '+PONG' || $result === 'PONG';
        } catch (RedisException) { // @codeCoverageIgnore
            return false; // @codeCoverageIgnore
        }
    }

    /**
     * Convert a TTL expressed as seconds or a DateInterval into seconds.
     *
     * A null TTL falls back to the configured default TTL.
     *
     * @param int|DateInterval|null $ttl The TTL to convert.
     * @return int The TTL in seconds.
     */
    private function calculateTTLInSeconds(int|DateInterval|null $ttl): int
    {
        if (null === $ttl) {
            $ttl = $this->defaultTTL;
        }

        if ($ttl instanceof DateInterval) {
            return new DateTimeImmutable()->add($ttl)->getTimestamp() - time();
        }

        return $ttl;
    }
}
