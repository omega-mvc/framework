<?php

/**
 * Part of Omega - Tests\Facades Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

declare(strict_types=1);

namespace Tests\Facades\Sample;

use Omega\Collection\Collection;
use Omega\Facade\AbstractFacade;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Test facade used to validate the facade resolution mechanism.
 *
 * This class simply points the facade accessor to the Collection class,
 * allowing assertions to be made on static call forwarding behavior and
 * instance caching in the underlying AbstractFacade implementation.
 *
 * @category   Tests
 * @package    Facades
 * @subpackage Sample
 * @link       https://omega-mvc.github.io
 * @author     Adriano Giovannini <agisoftt@gmail.com>
 * @copyright  Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version    2.0.0
 *
 * @method static bool has(string $key)
 */
#[CoversClass(AbstractFacade::class)]
#[CoversClass(Collection::class)]
final class FacadesTestClass extends AbstractFacade
{
    /**
     * {@inheritdoc}
     */
    public static function getFacadeAccessor(): string
    {
        return Collection::class;
    }
}
