<?php

/**
 * Part of Omega - Tests\Router Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

declare(strict_types=1);

namespace Tests\Router\Support;

use Attribute;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Class MarkerAttribute
 *
 * An irrelevant class-level attribute used to verify that the Router ignores
 * attributes that are neither Middleware, Name nor Prefix while scanning a
 * controller class for route definitions.
 *
 * @category   Tests
 * @package    Router
 * @subpackage Support
 * @link       https://omega-mvc.github.io
 * @author     Adriano Giovannini <agisoftt@gmail.com>
 * @copyright  Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version    2.0.0
 */
#[Attribute(Attribute::TARGET_CLASS)]
#[CoversNothing]
final class MarkerAttribute
{
}
