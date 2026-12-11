<?php

declare(strict_types=1);

namespace Tests\Database\Query\Join\Fixtures;

use Omega\Database\Query\Join\AbstractJoin;

/**
 * Concrete join used to exercise the base AbstractJoin implementation.
 *
 * It intentionally does not override joinBuilder(), so the default
 * implementation returning the raw join string can be covered.
 */
final class ConcreteJoin extends AbstractJoin
{
    /**
     * Expose the configured main table.
     *
     * @return string Main table name
     */
    public function mainTableName(): string
    {
        return $this->mainTable;
    }

    /**
     * Expose the configured reference table.
     *
     * @return string Reference table name
     */
    public function tableName(): string
    {
        return $this->tableName;
    }

    /**
     * Seed the raw join string for base builder tests.
     *
     * @param string $stringJoin Raw join SQL
     * @return void
     */
    public function setRawJoin(string $stringJoin): void
    {
        $this->stringJoin = $stringJoin;
    }
}
