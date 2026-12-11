<?php

declare(strict_types=1);

namespace Tests\Database\Schema\Fixtures;

use Omega\Database\Schema\Query;
use Omega\Database\Schema\SchemaConnectionInterface;

final class ConcreteQuery extends Query
{
    public function __construct(SchemaConnectionInterface $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * @param string[] $items
     */
    public function joinItems(array $items, string $separator = ' '): string
    {
        return $this->join($items, $separator);
    }
}
