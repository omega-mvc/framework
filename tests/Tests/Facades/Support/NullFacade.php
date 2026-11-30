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

namespace Tests\Facades\Support;

use Omega\Application\ApplicationInterface;
use Omega\Facade\AbstractFacade;

/**
 * A facade that intentionally points to a non-existent service.
 *
 * This class is used in tests to simulate scenarios where the underlying
 * service is not bound or registered in the container. It allows testing
 * error handling and fallback behaviors in code that uses facades.
 *
 * @category   Tests
 * @package    Facades
 * @subpackage Support
 * @link       https://omega-mvc.github.io
 * @author     Adriano Giovannini <agisoftt@gmail.com>
 * @copyright  Copyright (c) 2025 - 2026 Adriano Giovannini
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version    2.0.0
 *
 * @method static bool has(string $key)
 */
class NullFacade extends AbstractFacade
{
    protected static ?ApplicationInterface $app = null;

    /**
     * Get the service container key that this facade resolves.
     *
     * For NullFacade, this intentionally returns a key that does not exist
     * to test failure handling.
     *
     * @return string The container accessor key
     */
    public static function getFacadeAccessor(): string
    {
        return 'i.do.not.exist';
    }
}
