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

namespace Omega\Cache\Exceptions;

use InvalidArgumentException;
use Psr\SimpleCache\InvalidArgumentException as PsrInvalidArgumentExceptionInterface;

use function sprintf;

/**
 * Class CacheConfigurationException
 *
 * This exception is thrown when a cache storage is misconfigured or required
 * options are missing. It indicates that the cache system cannot be initialized
 * due to invalid or incomplete configuration parameters.
 *
 * @category   Omega
 * @package    Cache
 * @subpackage Exceptions
 * @link       https://omega-mvc.github.io
 * @author     Adriano Giovannini <agisoftt@gmail.com>
 * @copyright  Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license    https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version    2.0.0
 */
class CacheConfigurationException extends InvalidArgumentException implements PsrInvalidArgumentExceptionInterface
{
    /**
     * Create a new CacheConfigurationException instance.
     *
     * @param string $message An optional reason why the cache configuration is invalid.
     */
    public function __construct(string $message = '')
    {
        parent::__construct(
            '' === $message
                ? 'Invalid cache configuration: a required option is missing or has an invalid value.'
                : sprintf('Invalid cache configuration: %s', $message)
        );
    }
}
