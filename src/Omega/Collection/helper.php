<?php

/**
 * Part of Omega - Collection Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

/** @noinspection PhpMissingParamTypeInspection Don't touch this suppression. */

declare(strict_types=1);

namespace Omega\Collection;

use function array_filter;
use function array_key_exists;
use function array_map;
use function array_slice;
use function array_values;
use function count;
use function explode;
use function is_array;

/**
 * This file contains helper functions to work with Collection and arrays:
 *
 * 1. `collection()` - creates a mutable Collection instance from an iterable.
 * 2. `collection_immutable()` - creates an immutable Collection instance from an iterable.
 * 3. `data_get()` - retrieves a value from a nested array using "dot" notation,
 *    supporting wildcards (*) and a default value when the key does not exist.
 *
 * These helpers provide convenient shortcuts for interacting with collections
 * in a functional and chainable style, improving code readability and reducing boilerplate.
 *
 * @category  Omega
 * @package   Collection
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

/**
 * Create a new mutable collection instance.
 *
 * @template TKey of array-key
 * @template TValue
 * @param array<TKey, TValue> $collection Initial items for the collection
 * @return Collection<TKey, TValue> Returns a mutable Collection instance
 */
function collection(array $collection = []): Collection
{
    return new Collection($collection);
}

/**
 * Create a new immutable collection instance.
 *
 * @template TKey of array-key
 * @template TValue
 * @param array<TKey, TValue> $collection Initial items for the collection
 * @return CollectionImmutable<TKey, TValue> Returns an immutable Collection instance
 */
function collection_immutable(array $collection = []): CollectionImmutable
{
    return new CollectionImmutable($collection);
}

/**
 * Retrieve a value from a nested array using "dot" notation.
 *
 * Supports wildcard segments (`*`) to return multiple values from arrays of arrays.
 * If the key does not exist, the specified default value is returned.
 *
 * Example:
 * ```php
 * $array = [
 *     'users' => [
 *         ['name' => 'Alice'],
 *         ['name' => 'Bob'],
 *     ],
 * ];
 * data_get($array, 'users.*.name'); // ['Alice', 'Bob']
 * data_get($array, 'users.0.name'); // 'Alice'
 * data_get($array, 'users.2.name', 'Unknown'); // 'Unknown'
 * ```
 *
 * @template TValue
 * @template TGetDefault
 * @param array<array-key, TValue> $array   The array to retrieve values from
 * @param array-key                $key     The key string using dot notation
 * @param TGetDefault              $default Default value if the key does not exist
 * @return TValue|list<mixed>|TGetDefault|null Returns the value, multiple values, or the default
 */
function data_get(array $array, int|string $key, mixed $default = null): mixed
{
    /** @var list<string> $segments */
    $segments = explode('.', (string) $key);

    return data_get_segments($array, $segments, $default);
}

/**
 * Traverse the remaining segments of a dot-notation key.
 *
 * @param mixed        $current  Current value during traversal
 * @param list<string> $segments Segments still to traverse
 * @param mixed        $default  Value returned when a segment cannot be resolved
 * @return mixed The resolved value or the default
 */
function data_get_segments(mixed $current, array $segments, mixed $default): mixed
{
    if ([] === $segments) {
        return $current;
    }

    if (!is_array($current)) {
        return $default;
    }

    $segment = $segments[0];

    if ('*' === $segment) {
        return data_get_wildcard($current, array_slice($segments, 1), $default);
    }

    if (!array_key_exists($segment, $current)) {
        return $default;
    }

    return data_get_segments($current[$segment], array_slice($segments, 1), $default);
}

/**
 * Resolve a wildcard segment against the current array.
 *
 * @param array<array-key, mixed> $current  Items to walk
 * @param list<string>            $segments Segments after the wildcard
 * @param mixed                   $default  Value returned when no value matches
 * @return mixed The collected values or the default
 */
function data_get_wildcard(array $current, array $segments, mixed $default): mixed
{
    /** @var list<string> $suffix */
    $suffix = [] === $segments ? [''] : $segments;

    $values = array_values(array_filter(
        array_map(
            static fn (mixed $item): mixed => data_get_segments(is_array($item) ? $item : [], $suffix, null),
            $current
        ),
        static fn (mixed $value): bool => null !== $value
    ));

    return [] === $values ? $default : $values;
}
