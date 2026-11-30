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
 * Fixture class with an unresolvable constructor dependency.
 *
 * Used to assert that the container throws an exception when a dependency
 * cannot be resolved.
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
final class ClassWithMissingDependency
{
    /**
     * @param UnresolvableInterface $dep Unresolvable dependency used to trigger resolution errors.
     */
    public function __construct(private UnresolvableInterface $dep)
    {
    }

    /**
     * Get the unresolvable dependency.
     *
     * @return UnresolvableInterface
     */
    public function getDep(): UnresolvableInterface
    {
        return $this->dep;
    }
}
