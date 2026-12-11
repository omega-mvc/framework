<?php

declare(strict_types=1);

namespace Tests\Database\Query\Fixtures;

use Omega\Database\ConnectionInterface;
use Omega\Database\Query\AbstractExecute;
use Omega\Database\Query\Bind;

/**
 * Concrete executable query used to exercise AbstractExecute::execute().
 *
 * It stores the raw SQL string and assigns it to the internal query
 * property inside builder(), so every execution path can be controlled
 * directly from the test case.
 */
final class ConcreteExecute extends AbstractExecute
{
    /**
     * @param ConnectionInterface $pdo      Database connection.
     * @param string              $rawQuery Raw SQL string produced by builder().
     * @param Bind[]              $binds    Binds to apply before execution.
     * @return void
     */
    public function __construct(
        ConnectionInterface $pdo,
        private string $rawQuery = '',
        array $binds = []
    ) {
        $this->pdo   = $pdo;
        $this->binds = $binds;
    }

    /**
     * Build the SQL query by promoting the raw string.
     *
     * @return string The generated SQL query.
     */
    protected function builder(): string
    {
        return $this->query = $this->rawQuery;
    }
}
