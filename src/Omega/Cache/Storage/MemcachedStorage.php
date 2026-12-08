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
use Memcached as PhpMemcached;
use MemcachedException;
use Omega\Cache\AbstractCache;
use Psr\SimpleCache\InvalidArgumentException;

use function array_walk;
use function extension_loaded;
use function is_int;
use function is_string;
use function serialize;
use function unserialize;

/**
 * Memcached-backed cache storage implementation.
 *
 * Stores serialized cache entries in one or more Memcached servers. The
 * constructor accepts either a single host/port pair or an explicit server
 * list, together with optional SASL credentials, a connection timeout, and a
 * key prefix. Expiration values are converted to whole seconds before being
 * passed to Memcached.
 *
 * The Memcached extension must be installed and a server must be reachable;
 * {@see self::isSupported()} reports whether the current environment can use
 * this driver.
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
class MemcachedStorage extends AbstractCache
{
    /** @var PhpMemcached The underlying Memcached client. */
    private PhpMemcached $memcached;

    /** @var string Prefix applied to every cache key to namespace entries. */
    private string $prefix;

    /**
     * Create a new Memcached cache storage instance.
     *
     * @param array{
     *     ttl?: int|DateInterval,
     *     servers?: list<array{host: string, port: int}>,
     *     host?: string,
     *     port?: int,
     *     username?: string,
     *     password?: string,
     *     prefix?: string,
     *     timeout?: int,
     * } $options Configuration options for the storage.
     * @return void
     */
    public function __construct(array $options)
    {
        parent::__construct($options['ttl'] ?? 3600);

        $this->memcached = new PhpMemcached();

        /**
         * @param array<string, mixed> $options
         */
        (static function (array $options, PhpMemcached $memcached): void {
            if (isset($options['timeout'])) {
                $memcached->setOption(PhpMemcached::OPT_CONNECT_TIMEOUT, (int) $options['timeout']);
            }
        })($options, $this->memcached);

        /**
         * @param array<string, mixed> $options
         * @return list<array{host: string, port: int}>
         */
        $servers = (static function (array $options): array {
            if (isset($options['servers'])) {
                return $options['servers'];
            }

            return [[
                'host' => $options['host'] ?? '127.0.0.1',
                'port' => $options['port'] ?? 11211,
            ]];
        })($options);

        $memcached = $this->memcached;

        /**
         * @param array{host: string, port: int} $server
         */
        array_walk($servers, static function (array $server) use ($memcached): void {
            $memcached->addServer((string) $server['host'], (int) $server['port']);
        });

        /**
         * @param array<string, mixed> $options
         */
        (static function (array $options, PhpMemcached $memcached): void {
            if (isset($options['username'], $options['password'])) {
                $memcached->setSaslAuthData((string) $options['username'], (string) $options['password']);
            }
        })($options, $this->memcached);

        $this->prefix = (string) ($options['prefix'] ?? '');
    }

    /**
     * {@inheritdoc}
     */
    public static function isSupported(): bool
    {
        if (!extension_loaded('memcached')) {
            return false; // @codeCoverageIgnore
        }

        try {
            $memcached = new PhpMemcached();
            $memcached->addServer('127.0.0.1', 11211);

            $memcached->getVersion();

            return $memcached->getResultCode() === PhpMemcached::RES_SUCCESS;
        } catch (MemcachedException) { // @codeCoverageIgnore
            return false; // @codeCoverageIgnore
        }
    }

    /**
     * {@inheritdoc}
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->memcached->get($this->prefix . $key);

        if (PhpMemcached::RES_NOTFOUND === $this->memcached->getResultCode()) {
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

        return $this->memcached->set($this->prefix . $key, $serializedValue, $seconds);
    }

    /**
     * {@inheritdoc}
     */
    public function delete(string $key): bool
    {
        return $this->memcached->delete($this->prefix . $key);
    }

    /**
     * {@inheritdoc}
     */
    public function clear(): bool
    {
        return $this->memcached->flush();
    }

    /**
     * {@inheritdoc}
     *
     * @throws InvalidArgumentException if the argument passed at the cache is invalid.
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
     * @return bool teturn true on success and false on failure.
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
     * @throws InvalidArgumentException if the argument passed at the cache is invalid.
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
        $this->memcached->get($this->prefix . $key);

        return PhpMemcached::RES_NOTFOUND !== $this->memcached->getResultCode();
    }

    /**
     * {@inheritdoc}
     *
     * @throws InvalidArgumentException If the stored value is not an integer.
     */
    public function increment(string $key, int $value): int
    {
        if (false === $this->has($key)) {
            $this->set($key, $value, $this->defaultTTL);

            return $value;
        }

        $currentValue = $this->get($key);

        if (false === is_int($currentValue)) {
            throw new \InvalidArgumentException('Value to increment must be an integer.');
        }

        $newValue = $currentValue + $value;

        $this->set($key, $newValue, $this->defaultTTL);

        return $newValue;
    }

    /**
     * {@inheritdoc}
     *
     * @throws InvalidArgumentException if the argument passed at the cache is invalid.
     */
    public function decrement(string $key, int $value): int
    {
        return $this->increment($key, -1 * $value);
    }

    /**
     * {@inheritdoc}
     *
     * @throws InvalidArgumentException if the argument passed at the cache is invalid.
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
     * Convert a TTL expressed as seconds or a DateInterval into seconds.
     *
     * @param int|DateInterval|null $ttl The TTL to convert.
     * @return int The TTL in seconds.
     */
    private function calculateTTLInSeconds(int|DateInterval|null $ttl): int
    {
        if (null === $ttl) {
            return $this->resolveDefaultTTL();
        }

        if ($ttl instanceof DateInterval) {
            return $this->intervalToSeconds($ttl);
        }

        return $ttl;
    }

    /**
     * Resolve the configured default TTL to whole seconds.
     *
     * @return int The default TTL in seconds.
     */
    private function resolveDefaultTTL(): int
    {
        if ($this->defaultTTL instanceof DateInterval) {
            return $this->intervalToSeconds($this->defaultTTL);
        }

        return $this->defaultTTL;
    }

    /**
     * Convert a DateInterval into a number of seconds from the current time.
     *
     * @param DateInterval $interval The interval to convert.
     * @return int The interval length in seconds.
     */
    private function intervalToSeconds(DateInterval $interval): int
    {
        $now = new DateTimeImmutable();

        return $now->add($interval)->getTimestamp() - $now->getTimestamp();
    }
}
