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
use Omega\Database\Query\Delete;
use Omega\Database\Query\InnerQuery;
use Omega\Database\Query\Insert;
use Omega\Database\Query\Replace;
use Omega\Database\Query\Select;
use Omega\Database\Query\Table;
use Omega\Database\Query\Update;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Table::class)]
final class TableTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo = $this->createStub(ConnectionInterface::class);
    }

    public function testItCreatesAnInsertBuilder(): void
    {
        $table = new Table('users', $this->pdo);

        $this->assertInstanceOf(Insert::class, $table->insert());
    }

    public function testItCreatesAReplaceBuilder(): void
    {
        $table = new Table('users', $this->pdo);

        $this->assertInstanceOf(Replace::class, $table->replace());
    }

    public function testItCreatesASelectBuilder(): void
    {
        $table = new Table('users', $this->pdo);

        $this->assertInstanceOf(Select::class, $table->select());
    }

    public function testItCreatesAnUpdateBuilder(): void
    {
        $table = new Table('users', $this->pdo);

        $this->assertInstanceOf(Update::class, $table->update());
    }

    public function testItCreatesADeleteBuilder(): void
    {
        $table = new Table('users', $this->pdo);

        $this->assertInstanceOf(Delete::class, $table->delete());
    }

    public function testItRejectsDmlOperationsOnASubquery(): void
    {
        $table = new Table(new InnerQuery(table: 'users'), $this->pdo);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('DML operations require a plain table name, not a subquery.');

        $table->insert();
    }

    public function testItReturnsTheTableColumnsMetadata(): void
    {
        $rows = [
            [
                'COLUMN_NAME'      => 'id',
                'COLUMN_TYPE'      => 'int',
                'CHARACTER_SET_NAME' => null,
                'COLLATION_NAME'   => null,
                'IS_NULLABLE'      => 'NO',
                'ORDINAL_POSITION' => 1,
                'COLUMN_KEY'       => 'PRI',
            ],
        ];

        $pdo = $this->createMock(ConnectionInterface::class);
        $pdo->expects($this->once())
            ->method('query')
            ->with($this->stringContains('INFORMATION_SCHEMA.COLUMNS'))
            ->willReturnSelf()
        ;
        $pdo->expects($this->once())
            ->method('bind')
            ->with(':table', 'users')
            ->willReturnSelf()
        ;
        $pdo->expects($this->once())
            ->method('resultset')
            ->willReturn($rows)
        ;

        $table = new Table('users', $pdo);

        $this->assertSame($rows, $table->info());
    }

    public function testItReturnsAnEmptyArrayWhenTheMetadataQueryFails(): void
    {
        $pdo = $this->createStub(ConnectionInterface::class);
        $pdo->method('resultset')->willReturn(false);

        $table = new Table('users', $pdo);

        $this->assertSame([], $table->info());
    }
}
