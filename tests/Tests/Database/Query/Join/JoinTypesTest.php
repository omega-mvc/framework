<?php

declare(strict_types=1);

namespace Tests\Database\Query\Join;

use Omega\Database\Query\Join\CrossJoin;
use Omega\Database\Query\Join\FullJoin;
use Omega\Database\Query\Join\InnerJoin;
use Omega\Database\Query\Join\LeftJoin;
use Omega\Database\Query\Join\RightJoin;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(CrossJoin::class)]
#[CoversClass(FullJoin::class)]
#[CoversClass(InnerJoin::class)]
#[CoversClass(LeftJoin::class)]
#[CoversClass(RightJoin::class)]
final class JoinTypesTest extends TestCase
{
    public function testItBuildsTheCrossJoinClause(): void
    {
        $join = CrossJoin::ref('roles', 'id')('users');

        self::assertSame('CROSS JOIN roles', (string) $join);
    }

    public function testItBuildsTheInnerJoinClause(): void
    {
        $join = InnerJoin::ref('roles', 'id')('users');

        self::assertSame('INNER JOIN roles ON users.id = roles.id', (string) $join);
    }

    public function testItBuildsTheLeftJoinClause(): void
    {
        $join = LeftJoin::ref('roles', 'id')('users');

        self::assertSame('LEFT JOIN roles ON users.id = roles.id', (string) $join);
    }

    public function testItBuildsTheRightJoinClause(): void
    {
        $join = RightJoin::ref('roles', 'id')('users');

        self::assertSame('RIGHT JOIN roles ON users.id = roles.id', (string) $join);
    }

    public function testItBuildsTheFullOuterJoinClause(): void
    {
        $join = FullJoin::ref('roles', 'id')('users');

        self::assertSame('FULL OUTER JOIN roles ON users.id = roles.id', (string) $join);
    }
}
