<?php

/**
 * Part of Omega - Tests\Database\Query Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

declare(strict_types=1);

namespace Tests\Database\Query\Fixtures;

use Omega\Database\ConnectionInterface;
use Omega\Database\Query\AbstractFetch;
use Omega\Database\Query\Bind;

/**
 * Concrete fetchable query used to exercise the AbstractFetch base class.
 */
final class ConcreteFetch extends AbstractFetch
{
    /**
     * @param Bind[] $binds
     */
    public function __construct(ConnectionInterface $pdo, private string $rawQuery = '', array $binds = [])
    {
        $this->pdo   = $pdo;
        $this->binds = $binds;
    }

    protected function builder(): string
    {
        return $this->query = $this->rawQuery;
    }
}
