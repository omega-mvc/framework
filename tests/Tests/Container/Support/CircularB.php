<?php

/**
 * Part of Omega - Tests\Container Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

declare(strict_types=1);

namespace Tests\Container\Support;

use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Test fixture used to simulate a circular dependency
 * between two classes for resolution error handling.
 *
 * @category   Tests
 * @package    Container
 * @subpackage Support
 * @link       https://omega-mvc.github.io
 * @author     Adriano Giovannini <agisoftt@gmail.com>
 * @copyright  Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version    2.0.0
 */
#[CoversNothing]
final class CircularB
{
    /**
     * @param CircularA $a Dependency creating a circular reference.
     */
    public function __construct(private CircularA $a)
    {
    }

    /**
     * Get the circular dependency.
     *
     * @return CircularA
     */
    public function getA(): CircularA
    {
        return $this->a;
    }
}
