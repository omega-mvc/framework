<?php

/**
 * Part of Omega - Config Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

declare(strict_types=1);

namespace Omega\Config\Source;

use Omega\Config\Exceptions\FileReadException;

use function file_get_contents;
use function is_array;
use function is_string;
use function sprintf;

/**
 * Base class for file-based configuration sources.
 *
 * This abstract class provides a foundation for configuration sources that load data
 * from files, such as JSON or XML. It includes logic to ensure the file can be read
 * correctly.
 *
 * @category   Omega
 * @package    Config
 * @subpackage Source
 * @link       https://omega-mvc.github.io
 * @author     Adriano Giovannini <agisoftt@gmail.com>
 * @copyright  Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version    2.0.0
 */
abstract class AbstractSource implements SourceInterface
{
    /**
     * Creates a new file-based configuration source.
     *
     * @param string $file The file path to load configuration from.
     * @return void
     */
    public function __construct(private readonly string $file)
    {
    }

    /**
     * Reads the content of the configuration file.
     *
     * @return string The file content as a string.
     * @throws FileReadException If the file cannot be read.
     */
    protected function fetchContent(): string
    {
        if (!is_readable($this->file)) {
            throw new FileReadException(
                sprintf(
                    "Failed to read configuration file: %s",
                    $this->file
                )
            );
        }

        $fileContent = file_get_contents($this->file);

        if (false === $fileContent) {
            throw new FileReadException(
                sprintf(
                    "Failed to read configuration file: %s",
                    $this->file
                )
            );
        }

        return $fileContent;
    }

    /**
     * Normalizes a value into a string-keyed configuration array.
     *
     * @param mixed $value The raw value to normalize.
     * @return array<string, mixed> The value as a string-keyed array, or an empty array.
     */
    protected function normalizeConfig(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $result = [];
        foreach ($value as $key => $item) {
            if (is_string($key)) {
                $result[$key] = $item;
            }
        }

        return $result;
    }
}
