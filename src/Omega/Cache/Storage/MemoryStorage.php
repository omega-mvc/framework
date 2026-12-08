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

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use Omega\Cache\AbstractCache;
use Omega\Cache\Traits\CacheTimeTrait;
use Psr\SimpleCache\InvalidArgumentException as PsrCacheInvalidArgumentException;

use function array_key_exists;
use function array_keys;
use function array_reduce;
use function count;
use function is_int;
use function time;

use const PHP_FLOAT_MAX;

/**
 * In-memory array-based cache storage implementation.
 *
 * This class provides a fast, ephemeral caching mechanism where all entries
 * are stored in memory using an internal array. It is ideal for testing
 * or short-lived caching scenarios and does not persist data between requests.
 *
 * Cache entries include metadata such as value, expiration timestamp, and
 * modification time. Expired items are automatically invalidated upon retrieval.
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
class MemoryStorage extends AbstractCache
{
    use CacheTimeTrait;

    /**
     * Internal array holding cached items and their metadata.
     *
     * Format:
     * ```php
     * [
     *   'key_name' => [
     *       'value'     => mixed,
     *       'timestamp' => int,    // expiration time
     *       'mtime'     => float,  // creation/modification time
     *   ],
     * ]
     * ```
     * @var array<string, array{value: mixed, timestamp?: int, mtime?: float}>
     */
    protected array $storage = [];

    /** @var int Maximum number of entries allowed before least-recently-written entries are evicted. */
    protected int $maxItems;

    /**
     * Memory constructor.
     *
     * Initializes a new Memory instance with the given options.
     *
     * Required keys in $options:
     * - 'ttl' : int|DateInterval  The default time-to-live for cache items.
     *
     * Optional keys in $options:
     * - 'maxItems' : int  Upper bound on entries kept in memory (default 1024).
     *
     * @param array{ttl?: int|DateInterval, maxItems?: int} $options Configuration options for the storage.
     * @return void
     */
    public function __construct(array $options)
    {
        parent::__construct($options['ttl'] ?? 3600);

        $this->maxItems = isset($options['maxItems']) && $options['maxItems'] > 0
            ? $options['maxItems']
            : 1024;
    }

    /**
     * {@inheritdoc}
     */
    public function get(string $key, mixed $default = null): mixed
    {
        if (false === array_key_exists($key, $this->storage)) {
            return $default;
        }

        $item = $this->storage[$key];

        $expiresAt = $item['timestamp'] ?? 0;

        if ($this->isExpired($expiresAt)) {
            $this->delete($key);

            return $default;
        }

        return $item['value'];
    }

    /**
     * {@inheritdoc}
     */
    public function set(string $key, mixed $value, int|DateInterval|null $ttl = null): bool
    {
        $this->gc();

        if (count($this->storage) >= $this->maxItems && !array_key_exists($key, $this->storage)) {
            $this->evictLeastRecentlyWritten();
        }

        $this->storage[$key] = [
            'value'     => $value,
            'timestamp' => $this->calculateExpirationTimestamp($ttl),
            'mtime'     => $this->createMtime(),
        ];

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function delete(string $key): bool
    {
        if ($this->has($key)) {
            unset($this->storage[$key]);

            return true;
        }

        return false;
    }

    /**
     * {@inheritdoc}
     */
    public function clear(): bool
    {
        $this->storage = [];

        return true;
    }

    /**
     * {@inheritdoc}
     *
     * @param iterable<string, mixed> $values The set of key-value pairs to cache.
     */
    public function setMultiple(iterable $values, int|DateInterval|null $ttl = null): bool
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value, $ttl);
        }

        return true;
    }

    /**
     * {@inheritdoc}
     */
    public function has(string $key): bool
    {
        return array_key_exists($key, $this->storage);
    }

    /**
     * {@inheritdoc}
     *
     * @throws PsrCacheInvalidArgumentException if the argument passed at the cache is invalid.
     */
    public function increment(string $key, int $value): int
    {
        if (false === $this->has($key)) {
            $this->set($key, $value, 0);

            return $value;
        }

        $currentValue = $this->storage[$key]['value'] ?? null;

        if (false === is_int($currentValue)) {
            throw new InvalidArgumentException('Value to increment must be an integer.');
        }

        $newValue = $currentValue + $value;

        $this->storage[$key]['value'] = $newValue;

        return $newValue;
    }

    /**
     * {@inheritdoc}
     */
    public function getInfo(string $key): array
    {
        return $this->storage[$key] ?? [];
    }

    /**
     * {@inheritdoc}
     */
    public function calculateExpirationTimestamp(int|DateInterval|DateTimeInterface|null $ttl): int
    {
        if ($ttl instanceof DateTimeInterface) {
            return $ttl->getTimestamp();
        }

        $ttl ??= $this->defaultTTL;

        if ($ttl instanceof DateInterval) {
            return new DateTimeImmutable()->add($ttl)->getTimestamp();
        }

        return new DateTimeImmutable()->add(new DateInterval("PT{$ttl}S"))->getTimestamp();
    }

    /**
     * {@inheritdoc}
     */
    public static function isSupported(): bool
    {
        return true;
    }

    /**
     * Garbage-collect entries whose TTL has expired but which were never read.
     *
     * Prevents the in-memory storage from growing without bound in a persistent
     * worker when keys are written with a TTL but never retrieved.
     *
     * @return void
     */
    private function gc(): void
    {
        foreach ($this->storage as $key => $item) {
            $expiresAt = $item['timestamp'] ?? 0;

            if ($this->isExpired($expiresAt)) {
                unset($this->storage[$key]);
            }
        }
    }

    /**
     * Evict the single least-recently-written entry to stay within the size cap.
     *
     * @return void
     */
    private function evictLeastRecentlyWritten(): void
    {
        $storage = $this->storage;

        /** @var array{0: ?string, 1: float} $state */
        $state = array_reduce(
            array_keys($storage),
            /**
             * @param array{0: ?string, 1: float} $state
             * @return array{0: ?string, 1: float}
             */
            static function (array $state, string $key) use ($storage): array {
                /** @noinspection PhpUnusedLocalVariableInspection */
                [$oldestKey, $oldestMtime] = $state;
                $mtime = (float) ($storage[$key]['mtime'] ?? 0);

                if ($mtime < $oldestMtime) {
                    return [$key, $mtime];
                }

                return $state;
            },
            [null, PHP_FLOAT_MAX]
        );

        if (null !== $state[0]) {
            unset($this->storage[$state[0]]);
        }
    }

    /**
     * Determines if a given timestamp indicates an expired cache item.
     *
     * @param int $timestamp The expiration timestamp of a cache item.
     * @return bool Returns true if the cache item has expired, false otherwise.
     */
    private function isExpired(int $timestamp): bool
    {
        return $timestamp !== 0 && time() >= $timestamp;
    }
}
