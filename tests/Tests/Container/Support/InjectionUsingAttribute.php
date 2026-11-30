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

/** @noinspection PhpGetterAndSetterCanBeReplacedWithPropertyHooksInspection */

declare(strict_types=1);

namespace Tests\Container\Support;

use Omega\Container\Attribute\Inject;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Demonstrates setter injection using the Inject attribute on a method.
 *
 * The container resolves the configured dependency and injects it
 * via the annotated setter method.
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
final class InjectionUsingAttribute
{
    /** @var string Injected dependency value */
    public string $dependency;

    /**
     * Injects the dependency using a named container entry.
     *
     * @param string $dependency Resolved dependency value.
     * @return void
     */
    #[Inject(['dependency' => 'foo'])]
    public function setDependency(string $dependency): void
    {
        $this->dependency = $dependency;
    }
}
