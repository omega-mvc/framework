<?php

declare(strict_types=1);

namespace Tests\Database\Query\Join;

use Omega\Database\Query\InnerQuery;
use Omega\Database\Query\Join\AbstractJoin;
use Omega\Database\Query\Join\InnerJoin;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Database\Query\Join\Fixtures\ConcreteJoin;
use Tests\TestCase;

#[CoversClass(AbstractJoin::class)]
final class AbstractJoinTest extends TestCase
{
    public function testItSetsTheMainTableWhenInvoked(): void
    {
        $join = new ConcreteJoin();

        $result = $join('users');

        self::assertSame($join, $result);
        self::assertSame('users', $join->mainTableName());
    }

    public function testItConvertsTheJoinToItsSqlString(): void
    {
        $join = InnerJoin::ref('roles', 'id');
        $join('users');

        self::assertSame('INNER JOIN roles ON users.id = roles.id', (string) $join);
    }

    public function testItReturnsTheRawJoinStringFromTheBaseBuilder(): void
    {
        $join = new ConcreteJoin();
        $join->setRawJoin('RAW JOIN users');

        self::assertSame('RAW JOIN users', $join->stringJoin());
        self::assertSame('RAW JOIN users', (string) $join);
    }

    public function testItSetsBothTablesWithTableRelation(): void
    {
        $join = new ConcreteJoin();

        $result = $join->tableRelation('users', 'roles');

        self::assertSame($join, $result);
        self::assertSame('users', $join->mainTableName());
        self::assertSame('roles', $join->tableName());
    }

    public function testItSetsTheMainTableWithTable(): void
    {
        $join = new ConcreteJoin();

        $result = $join->table('users');

        self::assertSame($join, $result);
        self::assertSame('users', $join->mainTableName());
        self::assertNull($join->getSubQuery());
    }

    public function testItAcceptsAnInnerQueryInRef(): void
    {
        $inner = new InnerQuery(null, 'roles');

        $join = InnerJoin::ref($inner, 'id');

        self::assertSame($inner, $join->getSubQuery());
        self::assertSame('INNER JOIN roles ON users.id = roles.id', (string) $join('users'));
    }
}
