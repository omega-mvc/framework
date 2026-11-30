<?php

/**
 * Part of Omega - Router Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

/** @noinspection PhpUnnecessaryCurlyVarSyntaxInspection */

declare(strict_types=1);

namespace Omega\Router;

use InvalidArgumentException;

use Omega\Router\Exceptions\MissingRouteParameterException;
use Omega\Router\Exceptions\RouteUrlNotFullyResolvedException;
use Omega\Router\Exceptions\UnknownRoutePatternException;

use function array_any;
use function array_filter;
use function array_find_key;
use function array_is_list;
use function array_merge;
use function array_walk;
use function preg_match;
use function preg_match_all;
use function preg_quote;
use function preg_replace;
use function str_contains;
use function substr_count;
use function trim;

use const ARRAY_FILTER_USE_BOTH;

/**
 * Class RouteUrlBuilder
 *
 * Builds URLs from routes and parameters, validating them against
 * defined patterns. Supports both named and positional parameters.
 *
 * @category  Omega
 * @package   Router
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */
class RouteUrlBuilder
{
    /**
     * RouteUrlBuilder constructor.
     *
     * @param array<string, string> $patterns Optional custom patterns for placeholders.
     * @return void
     * @noinspection PhpGetterAndSetterCanBeReplacedWithPropertyHooksInspection
     */
    public function __construct(private array $patterns = [])
    {
    }

    /**
     * Build a URL from a Route and parameters.
     *
     * @param Route                              $route      Route object containing URI and patterns.
     * @param array<string|int, string|int|bool> $parameters Associative or indexed parameters to fill
     *                                                       in the route placeholders.
     * @return string Final URL with parameters replaced.
     */
    public function buildUrl(Route $route, array $parameters): string
    {
        $uri = $route['uri'];
        $url = is_string($uri) ? $uri : '';

        $patternMap = $this->patterns;
        $routePatterns = is_array($route['patterns'] ?? null) ? $route['patterns'] : [];
        $patternMap = array_merge($patternMap, array_filter(
            $routePatterns,
            static fn (mixed $patternKey, mixed $patternValue): bool => is_string($patternKey)
                && is_string($patternValue),
            ARRAY_FILTER_USE_BOTH
        ));

        $isAssociative = !array_is_list($parameters);

        $url = $this->processNamedParameters($url, $parameters, $patternMap, $isAssociative);
        $url = $this->processPatternPlaceholders($url, $parameters, $patternMap, $isAssociative);
        $this->validateAllParametersProcessed($url, $patternMap);

        return $url;
    }

    /**
     * Add or merge additional patterns for URL building.
     *
     * @param array<string, string> $patterns Associative array of pattern => regex.
     * @return void
     */
    public function addPatterns(array $patterns): void
    {
        $this->patterns = array_merge($this->patterns, $patterns);
    }

    /**
     * Get the currently registered patterns.
     *
     * @return array<string, string> Array of pattern => regex.
     */
    public function getPatterns(): array
    {
        return $this->patterns;
    }

    /**
     * Process named parameters in the URL.
     *
     * @param string                           $url           URL containing placeholders.
     * @param array<string|int, string|int|bool> $parameters     Parameters to replace in the URL.
     * @param array<string, string>            $patternMap    Map of patterns to regex.
     * @param bool                             $isAssociative True if parameters are associative, false if indexed.
     * @return string URL with named parameters replaced.
     */
    private function processNamedParameters(
        string $url,
        array $parameters,
        array $patternMap,
        bool $isAssociative
    ): string {
        $paramIndex = 0;

        $result = preg_replace_callback(
            '/\(([^:)]+):([^)]+)\)/',
            function (array $matches) use ($parameters, $isAssociative, &$paramIndex, $patternMap) {
                $paramName   = $matches[1];
                $patternType = $matches[2];
                $patternKey  = "(:{$patternType})";

                $this->validatePatternExists($patternKey, $patternMap);

                $value = $this->extractParameterValue($parameters, $paramName, $paramIndex, $isAssociative);

                if (false === $isAssociative) {
                    $paramIndex++;
                }

                $this->validateParameterAgainstPattern($value, $paramName, $patternKey, $patternMap[$patternKey], true);

                return (string) $value;
            },
            $url
        );

        return $result ?? $url;
    }

    /**
     * Process generic pattern placeholders in the URL.
     *
     * @param string                             $url           URL containing placeholders.
     * @param array<string|int, string|int|bool> $parameters    Parameters to replace.
     * @param array<string, string>              $patternMap    Map of pattern => regex.
     * @param bool                               $isAssociative True if parameters are associative.
     * @return string URL with patterns replaced.
     */
    private function processPatternPlaceholders(
        string $url,
        array $parameters,
        array $patternMap,
        bool $isAssociative
    ): string {
        $paramIndex = $isAssociative ? 0 : $this->countProcessedParameters($url);

        array_walk(
            $patternMap,
            function (
                string $regex,
                string $pattern
            ) use (
                $parameters,
                $isAssociative,
                &$url,
                &$paramIndex
            ): void {
                $occurrences = array_fill(0, substr_count($url, $pattern), null);
                array_walk(
                    $occurrences,
                    function () use ($parameters, $pattern, $regex, $isAssociative, &$url, &$paramIndex): void {
                        $value = $this->getNextParameterValue($parameters, $pattern, $paramIndex, $isAssociative);

                        $this->validateParameterAgainstPattern($value, $value, $pattern, $regex, false);

                        $replaced = preg_replace('/' . preg_quote($pattern, '/') . '/', (string) $value, $url, 1);
                        $url      = $replaced ?? $url;
                        $paramIndex++;
                    }
                );
            }
        );

        return $url;
    }

    /**
     * Validate that a given pattern key exists in the pattern map.
     *
     * @param string                 $patternKey Pattern key to check.
     * @param array<string, string>  $patternMap Map of patterns.
     * @return void
     * @throws UnknownRoutePatternException
     */
    private function validatePatternExists(string $patternKey, array $patternMap): void
    {
        if (!isset($patternMap[$patternKey])) {
            throw new UnknownRoutePatternException($patternKey);
        }
    }

    /**
     * Extract a parameter value from the parameters array.
     *
     * @param array<string|int, string|int|bool> $parameters Array of parameters.
     * @param string                             $paramName  Name of the parameter to extract.
     * @param int                                $paramIndex Index to use if parameters are numeric.
     * @param bool                               $isAssociative True if parameters are associative.
     * @return string|int|bool Value of the parameter.
     * @throws MissingRouteParameterException
     */
    private function extractParameterValue(
        array $parameters,
        string $paramName,
        int $paramIndex,
        bool $isAssociative
    ): string|int|bool {
        if ($isAssociative) {
            if (!isset($parameters[$paramName])) {
                throw MissingRouteParameterException::named($paramName);
            }

            return $parameters[$paramName];
        }

        if (!isset($parameters[$paramIndex])) {
            throw MissingRouteParameterException::namedIndexed($paramIndex, $paramName);
        }

        return $parameters[$paramIndex];
    }

    /**
     * Get the next parameter value for pattern replacement.
     *
     * @param array<string|int, string|int|bool> $parameters Array of parameters.
     * @param string                             $pattern     Pattern placeholder.
     * @param int                                $paramIndex  Index to use for numeric parameters.
     * @param bool                               $isAssociative True if parameters are associative.
     * @return string|int|bool Parameter value to replace pattern.
     * @throws MissingRouteParameterException
     */
    private function getNextParameterValue(
        array $parameters,
        string $pattern,
        int $paramIndex,
        bool $isAssociative
    ): string|int|bool {
        if ($isAssociative) {
            $patternName = trim($pattern, '(:)');

            if (isset($parameters[$patternName])) {
                return $parameters[$patternName];
            }

            if (isset($parameters[$paramIndex])) {
                return $parameters[$paramIndex];
            }

            throw MissingRouteParameterException::patternAssoc($pattern, $paramIndex);
        }

        if (isset($parameters[$paramIndex])) {
            return $parameters[$paramIndex];
        }

        throw MissingRouteParameterException::patternIndexed($paramIndex, $pattern);
    }

    /**
     * Validate that a parameter value matches its regex pattern.
     *
     * @param string|int|bool $value      Parameter value.
     * @param string|int|bool $identifier Parameter name or index for error messages.
     * @param string          $pattern    Pattern placeholder.
     * @param string          $regex      Regex to validate against.
     * @return void
     * @throws InvalidArgumentException
     */
    private function validateParameterAgainstPattern(
        string|int|bool $value,
        string|int|bool $identifier,
        string $pattern,
        string $regex,
        bool $named
    ): void {
        $stringValue = (string) $value;

        if (1 !== preg_match("/^{$regex}$/", $stringValue)) {
            if ($named) {
                throw new InvalidArgumentException(sprintf(
                    "Named parameter '%s' with value '%s' doesn't match pattern %s (%s)",
                    (string) $identifier,
                    (string) $value,
                    $pattern,
                    $regex
                ));
            }

            throw new InvalidArgumentException(sprintf(
                "Parameter '%s' doesn't match pattern %s (%s)",
                (string) $value,
                $pattern,
                $regex
            ));
        }
    }

    /**
     * Count how many parameters have been processed in a URL.
     *
     * @param string $originalUrl Original URL with placeholders.
     * @return int Number of processed parameters.
     */
    private function countProcessedParameters(string $originalUrl): int
    {
        $count = preg_match_all('/\([^:)]+:[^)]+\)/', $originalUrl);

        return $count === false ? 0 : $count;
    }

    /**
     * Ensure all named parameters and patterns have been processed in the URL.
     *
     * @param string                $url        Final URL.
     * @param array<string, string> $patternMap Pattern map to validate.
     * @return void
     * @throws RouteUrlNotFullyResolvedException
     */
    private function validateAllParametersProcessed(string $url, array $patternMap): void
    {
        if (preg_match('/\([^)]+:[^)]+\)/', $url)) {
            throw new RouteUrlNotFullyResolvedException(
                'Unresolved named placeholders remain in the generated URL.'
            );
        }

        $unresolved = array_find_key(
            $patternMap,
            static fn (string $regex, string $pattern): bool => str_contains($url, $pattern)
        );

        if (null !== $unresolved) {
            throw new RouteUrlNotFullyResolvedException(
                sprintf('Unresolved pattern "%s" remains in the generated URL.', $unresolved)
            );
        }
    }
}
