<?php

/**
 * Part of Omega - Testing Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

declare(strict_types=1);

namespace Omega\Testing;

use ArrayAccess;
use LogicException;
use Omega\Http\Response;
use Omega\Testing\Traits\ResponseStatusTrait;
use PHPUnit\Framework\Assert;

/**
 * Provides convenient assertions for testing HTTP responses.
 *
 * This helper class wraps a Response instance and exposes assertion methods
 * commonly used in integration and feature tests. It allows checking the
 * response status code, inspecting the returned content, and verifying that
 * specific text appears in the output.
 *
 * TestResponse is designed to offer a fluent and expressive API when writing
 * high-level tests that involve controllers, middleware, or the full
 * application lifecycle.
 *
 * @category  Omega
 * @package   Testing
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 *
 * @implements ArrayAccess<array-key, mixed>
 */
class TestResponse implements ArrayAccess
{
    use ResponseStatusTrait;

    /** @var Response The underlying HTTP response being tested. */
    protected Response $response;

    /** @var array<array-key, mixed> Decoded response content (associativo). */
    protected array $decoded = [];

    /**
     * Create a new TestResponse wrapper instance.
     *
     * @param Response $response The HTTP response to assert on.
     */
    public function __construct(Response $response)
    {
        $this->response = $response;

        $content = $response->getContent();

        if (is_array($content)) {
            $this->decoded = $content;
        } else {
            $decoded = json_decode($content, true);
            $this->decoded = is_array($decoded) ? $decoded : [];
        }
    }

    /**
     * Retrieve the raw content of the wrapped response.
     *
     * @return string The response body content.
     */
    public function getContent(): string
    {
        $content = $this->response->getContent();

        if (is_string($content)) {
            return $content;
        }

        $encoded = json_encode($content);

        return is_string($encoded) ? $encoded : '';
    }

    /**
     * Assert that the given text appears in the response content.
     *
     * @param string $text    The expected substring.
     * @param string $message Optional custom assertion message.
     *
     * @return void
     */
    public function assertSee(string $text, string $message = ''): void
    {
        Assert::assertStringContainsString($text, $this->getContent(), $message);
    }

    /**
     * Assert that the response has the expected HTTP status code.
     *
     * @param int    $code    Expected HTTP status code.
     * @param string $message Optional custom assertion message.
     *
     * @return void
     */
    public function assertStatusCode(int $code, string $message = ''): void
    {
        Assert::assertSame($code, $this->response->getStatusCode(), $message);
    }

    /**
     * Determine if the given key exists in the decoded response data.
     *
     * Part of the ArrayAccess implementation. Allows checking if a key is
     * present in the decoded response array via isset($testResponse[$key]).
     *
     * @param mixed $offset The key to check for existence.
     * @return bool True if the key exists, false otherwise.
     */
    public function offsetExists(mixed $offset): bool
    {
        if (!is_string($offset) && !is_int($offset)) {
            return false;
        }

        return isset($this->decoded[$offset]);
    }

    /**
     * Retrieve a value from the decoded response data by key.
     *
     * Part of the ArrayAccess implementation. Allows accessing values
     * like an array: $value = $testResponse[$key]. Returns null if
     * the key does not exist.
     *
     * @param mixed $offset The key to retrieve.
     * @return mixed The value associated with the key, or null if not set.
     */
    public function offsetGet(mixed $offset): mixed
    {
        if (!is_string($offset) && !is_int($offset)) {
            return null;
        }

        return $this->decoded[$offset] ?? null;
    }

    /**
     * Disallow setting values via array access.
     *
     * Part of the ArrayAccess implementation. TestResponse is read-only,
     * so attempting to assign a value with $testResponse[$key] = $value
     * will throw a LogicException.
     *
     * @param mixed $offset The key to set.
     * @param mixed $value  The value to assign.
     * @return void
     * @throws LogicException Always, as the response is immutable via array access.
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        throw new LogicException('TestResponse is read-only.');
    }

    /**
     * Disallow unsetting values via array access.
     *
     * Part of the ArrayAccess implementation. TestResponse is read-only,
     * so attempting to unset a key with unset($testResponse[$key])
     * will throw a LogicException.
     *
     * @param mixed $offset The key to unset.
     * @return void
     * @throws LogicException Always, as the response is immutable via array access.
     */
    public function offsetUnset(mixed $offset): void
    {
        throw new LogicException('TestResponse is read-only.');
    }

    /**
     * Retrieve the underlying Response instance.
     *
     * @return Response
     */
    public function getResponse(): Response
    {
        return $this->response;
    }
}
