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

use Omega\Database\Query\AbstractQuery;
use Omega\Database\Query\Bind;
use Omega\Database\Query\InnerQuery;

/**
 * Concrete query used to exercise the AbstractQuery base class.
 */
final class ConcreteQuery extends AbstractQuery
{
    /**
     * @param Bind[] $binds
     */
    public function __construct(array $binds = [])
    {
        $this->binds = $binds;
    }

    public function setTable(string $table): void
    {
        $this->table = $table;
    }

    public function setSubQuery(?InnerQuery $subQuery): void
    {
        $this->subQuery = $subQuery;
    }

    /**
     * @param string[] $column
     */
    public function setColumn(array $column): void
    {
        $this->column = $column;
    }

    /**
     * @param Bind[] $binds
     */
    public function setBinds(array $binds): void
    {
        $this->binds = $binds;
    }

    public function setLimitRange(int $start, int $end): void
    {
        $this->limitStart = $start;
        $this->limitEnd   = $end;
    }

    /**
     * @param string[] $where
     */
    public function setWhere(array $where): void
    {
        $this->where = $where;
    }

    /**
     * @param array<int, array{filters: array<string, array{value: bool|int|string|null, comparison: string, bind: string, 0: bool}>, strict: bool}> $groupFilters
     */
    public function setGroupFilters(array $groupFilters): void
    {
        $this->groupFilters = $groupFilters;
    }

    /**
     * @param array<string, array{value: bool|int|string|null, comparison: string, bind: string, 0: bool}> $filters
     */
    public function setFilters(array $filters): void
    {
        $this->filters = $filters;
    }

    public function setStrictMode(bool $strict): void
    {
        $this->strictMode = $strict;
    }

    /**
     * @param array{filters: array<string, array{value: bool|int|string|null, comparison: string, bind: string, 0: bool}>, strict: bool} $group
     */
    public function splitFilterGroup(array $group): string
    {
        return $this->splitFilters($group);
    }

    public function build(): string
    {
        return $this->builder();
    }
}
