<?php

/**
 * Part of Omega - Queue Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

declare(strict_types=1);

namespace Omega\Queue\Exception;

use function sprintf;

class UnknownDriverException extends QueueException
{
    public function __construct(string $driverName)
    {
        parent::__construct(
            sprintf('Unknown queue driver: "%s".', $driverName)
        );
    }
}
