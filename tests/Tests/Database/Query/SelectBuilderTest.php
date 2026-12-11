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

namespace Tests\Database\Query;

use LogicException;
use Omega\Database\ConnectionInterface;
use Omega\Database\Query\AbstractQuery;
use Omega\Database\Query\InnerQuery;
use Omega\Database\Query\Join\InnerJoin;
use Omega\Database\Query\Query;
use Omega\Database\Query\Select;
use PHPUnit\Framework\Attributes\CoversClass;
use ReflectionProperty;
use Tests\TestCase;

#[CoversClass(Select::class)]
final class SelectBuilderTest extends TestCase
{
    private ConnectionInterface $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->createStub(ConnectionInterface::class);
    }

    public function testItCreatesASelectThroughTheStaticFactory(): void
    {
        $select = Select::from('users', ['id', 'name'], $this->connection);

        $this->assertStringContainsString('SELECT id, name FROM users', (string) $select);
    }

    public function testItAcceptsCustomQueryOptionsWithAStringTable(): void
    {
        $select = new Select('users', ['id'], $this->connection, ['query' => 'SELECT 1']);

        $this->assertSame('SELECT 1', $this->readProperty($select, 'query'));
    }

    public function testItAcceptsCustomQueryOptionsWithAnInnerQuery(): void
    {
        $select = new Select(new InnerQuery(table: 'users'), ['id'], $this->connection, ['query' => 'SELECT 2']);

        $this->assertSame('SELECT 2', $this->readProperty($select, 'query'));
    }

    public function testItAcceptsAnInnerQueryWithoutOptions(): void
    {
        $select = new Select(new InnerQuery(table: 'users'), ['id'], $this->connection);

        $subQuery = $this->readProperty($select, 'subQuery');

        $this->assertInstanceOf(InnerQuery::class, $subQuery);
        $this->assertSame('users', $subQuery->getAlias());
    }

    public function testItSetsALimitRange(): void
    {
        $select = new Select('users', ['id'], $this->connection);

        $select->limit(5, 10);

        $this->assertStringContainsString('LIMIT 5, 10', (string) $select);
    }

    public function testItSetsOnlyTheLimitEnd(): void
    {
        $select = new Select('users', ['id'], $this->connection);

        $select->limitEnd(10);

        $this->assertStringContainsString('LIMIT 10', (string) $select);
    }

    public function testItSetsLimitAndOffsetTogether(): void
    {
        $select = new Select('users', ['id'], $this->connection);

        $select->limitOffset(5, 10);

        $this->assertStringContainsString('LIMIT 5 OFFSET 10', (string) $select);
    }

    public function testItOrdersByColumnPresenceAndAbsence(): void
    {
        $select = new Select('users', ['id'], $this->connection);

        $select
            ->orderIfNotNull('name')
            ->orderIfNull('email')
        ;

        $query = (string) $select;

        $this->assertStringContainsString('ORDER BY users.name IS NOT NULL ASC', $query);
        $this->assertStringContainsString('users.email IS NULL ASC', $query);
    }

    public function testItOrdersByTheBaseTableWhenThereIsNoSubQuery(): void
    {
        $select = new Select('users', ['id'], $this->connection);

        (new ReflectionProperty(AbstractQuery::class, 'subQuery'))->setValue($select, null);
        (new ReflectionProperty(AbstractQuery::class, 'table'))->setValue($select, 'users');

        $select->order('id', Query::ORDER_DESC);

        $this->assertSame(['users.id' => 'DESC'], $this->readProperty($select, 'sortOrder'));
    }

    public function testItRejectsAJoinWithoutATableReference(): void
    {
        $select = new Select('users', ['id'], $this->connection);

        (new ReflectionProperty(AbstractQuery::class, 'subQuery'))->setValue($select, null);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Cannot join a select without a table reference.');

        $select->join(InnerJoin::ref('roles', 'id'));
    }

    public function testItRestoresPaginationAndSortingFromAReference(): void
    {
        $select = new Select('users', ['id'], $this->connection);

        $select->sortOrderRef(2, 3, 4, ['users.id' => 'DESC']);

        $query = (string) $select;

        $this->assertStringContainsString('ORDER BY users.id DESC', $query);
        $this->assertStringContainsString('LIMIT 2, 3', $query);
    }

    private function readProperty(object $object, string $property): mixed
    {
        return (new ReflectionProperty(AbstractQuery::class, $property))->getValue($object);
    }
}
