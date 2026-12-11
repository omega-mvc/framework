<?php

declare(strict_types=1);

namespace Tests\Database\Schema;

use Omega\Database\Schema\Query;
use Omega\Database\Schema\SchemaConnectionInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Database\Schema\Fixtures\ConcreteQuery;
use Tests\TestCase;

#[CoversClass(Query::class)]
final class QueryTest extends TestCase
{
    public function testItReturnsAnEmptyQueryWhenNoBuilderIsDefined(): void
    {
        $pdo = $this->createStub(SchemaConnectionInterface::class);

        $this->assertSame('', (string) new ConcreteQuery($pdo));
    }

    public function testItJoinsOnlyNonEmptyItems(): void
    {
        $pdo = $this->createStub(SchemaConnectionInterface::class);

        $query = new ConcreteQuery($pdo);

        $this->assertSame('a b', $query->joinItems(['a', '', 'b']));
        $this->assertSame('a-b', $query->joinItems(['a', '', 'b'], '-'));
    }

    public function testItExecutesTheBuiltQuery(): void
    {
        $pdo = $this->createStub(SchemaConnectionInterface::class);
        $pdo->method('query')->willReturnSelf();
        $pdo->method('execute')->willReturn(true);

        $this->assertTrue((new ConcreteQuery($pdo))->execute());
    }
}
