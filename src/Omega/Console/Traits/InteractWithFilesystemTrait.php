<?php

/**
 * Part of Omega - Console Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

declare(strict_types=1);

namespace Omega\Console\Traits;

use FilesystemIterator;

use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function basename;
use function fnmatch;
use function is_dir;
use function is_link;
use function iterator_to_array;
use function realpath;
use function sort;
use function str_starts_with;

/**
 * Trait providing filesystem utilities for console commands or services.
 *
 * This trait allows searching for files recursively in a directory,
 * using one or more patterns and optional exclusions.
 * It is intended to be reusable in any context that requires
 * filesystem interaction without coupling to specific commands.
 *
 * Example usage:
 * ```
 * $files = $this->findFiles('/path/to/dir', ['*.php', '*.twig'], ['Test*.php']);
 * ```
 *
 * @category   Omega
 * @package    Console
 * @subpackage Traits
 * @link       https://omega-mvc.github.io
 * @author     Adriano Giovannini <agisoftt@gmail.com>
 * @copyright  Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version    2.0.0
 */
trait InteractWithFilesystemTrait
{
    /**
     * Recursively searches for files in a directory matching given patterns.
     *
     * Matching is performed against the file name with fnmatch() glob patterns,
     * mirroring the previous Symfony Finder based behavior without the external
     * dependency. Hidden files and symlinks are ignored, and results are sorted
     * by path for deterministic output.
     *
     * @param string               $directory Directory to search in.
     * @param string|string[]      $patterns  A pattern or an array of patterns to match (e.g., '*.php').
     * @param string[]             $exclude   An array of patterns to exclude (e.g., ['Test*.php']).
     * @return array<int,string>             An array of absolute paths of the matched files.
     */
    protected function findFiles(string $directory, string|array $patterns = '*', array $exclude = []): array
    {
        if (!is_dir($directory)) {
            return [];
        }

        $patterns = (array) $patterns;

        $paths = array_filter(
            $this->collectFiles($directory),
            static fn (string $path): bool => !str_starts_with(basename($path), '.')
        );
        $paths = array_filter(
            $paths,
            fn (string $path): bool => !$this->matchesAnyPattern(basename($path), $exclude)
        );
        $paths = array_filter(
            $paths,
            fn (string $path): bool => $this->matchesAnyPattern(basename($path), $patterns)
        );

        $files = array_map(static fn (string $path): string => (string) realpath($path), $paths);

        sort($files);

        return $files;
    }

    /**
     * Recursively collect the absolute paths of every file in a directory subtree.
     *
     * Symlinked entries are skipped to avoid infinite recursion, mirroring the
     * previous finder behavior of not following links.
     *
     * @param string $directory Directory to scan.
     * @return list<string> Absolute paths of every file in the subtree.
     */
    private function collectFiles(string $directory): array
    {
        $paths = array_keys(iterator_to_array(
            new FilesystemIterator($directory, FilesystemIterator::SKIP_DOTS)
        ));

        $paths = array_filter($paths, static fn (string $path): bool => !is_link($path));

        $directories = array_values(array_filter($paths, 'is_dir'));
        $files       = array_values(array_filter(
            array_filter($paths, static fn (string $path): bool => !is_dir($path)),
            'is_file'
        ));

        $nested = array_merge(...array_map(
            fn (string $path): array => $this->collectFiles($path),
            $directories
        ));

        return array_merge($nested, $files);
    }

    /**
     * Check whether a file name matches any of the given glob patterns.
     *
     * @param string   $name     File name to test.
     * @param string[] $patterns Glob patterns to match against.
     * @return bool True when at least one pattern matches.
     */
    private function matchesAnyPattern(string $name, array $patterns): bool
    {
        return [] !== array_filter(
            $patterns,
            static fn (string $pattern): bool => fnmatch($pattern, $name)
        );
    }
}
