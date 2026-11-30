<?php

/**
 * Part of Omega - Tests\Support\Bootstrap Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

declare(strict_types=1);

namespace Tests\Application\Bootstrapper\Fixtures;

use Omega\Container\AbstractServiceProvider;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Class TestRegisterServiceProvider
 *
 * A minimal service provider used only for testing provider registration.
 * This provider does not register or boot any services. Its purpose is simply
 * to confirm that the application correctly stores and marks providers as
 * booted during the bootstrap phase.
 *
 * @category   Tests
 * @package    Support
 * @subpackage Bootstrap\Support
 * @link       https://omega-mvc.github.io
 * @author     Adriano Giovannini <agisoftt@gmail.com>
 * @copyright  Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version    2.0.0
 */
#[CoversClass(AbstractServiceProvider::class)]
final class TestRegisterServiceProvider extends AbstractServiceProvider
{
}
