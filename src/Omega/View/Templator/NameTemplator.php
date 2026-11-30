<?php

/**
 * Part of Omega - View Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

declare(strict_types=1);

namespace Omega\View\Templator;

use Omega\View\AbstractTemplatorParse;

use function preg_replace_callback;

/**
 * Handles variable output and raw content rendering within templates.
 *
 * Supports escaped output (`{{ }}`), unescaped output (`{!! !!}`),
 * and raw blocks that bypass parsing.
 *
 * @category   Omega
 * @package    View
 * @subpackage Templator
 * @link       https://omega-mvc.github.io
 * @author     Adriano Giovannini <agisoftt@gmail.com>
 * @copyright  Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version    2.0.0
 */
class NameTemplator extends AbstractTemplatorParse
{
    /**
     * {@inheritdoc}
     */
    public function parse(string $template): string
    {
        $pattern = '/{%\s*raw\s*%}(.*?){%\s*endraw\s*%}|{!!\s*(.*?)\s*!!}|{{\s*(.*?)\s*}}/s';

        return preg_replace_callback($pattern, function (array $matches) {

            // RAW
            if ($matches[1] !== '') {
                return $matches[1];
            }

            // Unescaped
            if (isset($matches[2]) && $matches[2] !== '') {
                return "<?php echo {$matches[2]}; ?>";
            }

            // Escaped
            if (isset($matches[3]) && $matches[3] !== '') {
                $content = trim($matches[3]);
                return "<?php echo htmlspecialchars({$content}); ?>";
            }

            return '';
        }, $template) ?? '';
    }
}
