<?php

/**
 * Part of Omega - Logging Package.
 * php version 8.3
 *
 * @link       https://omegamvc.github.io
 * @author     Adriano Giovannini <agisoftt@gmail.com>
 * @copyright  Copyright (c) 2024 - 2025 Adriano Giovannini (https://omegamvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version    1.0.0
 */

declare(strict_types=1);

namespace Omega\Logging\Exception;

use InvalidArgumentException;

/**
 * Class LogArgumentException.
 *
 * This exception is thrown when an invalid argument is passed to a logging-related method or function.
 * It extends the built-in InvalidArgumentException and is specific to logging operations within the Omega framework.
 *
 * @category   Omega
 * @package    Logging
 * @subpackage Exception
 * @link       https://omegamvc.github.io
 * @author     Adriano Giovannini <agisoftt@gmail.com>
 * @copyright  Copyright (c) 2024 - 2025 Adriano Giovannini (https://omegamvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version    1.0.0
 */
class LogArgumentException extends InvalidArgumentException
{
}
