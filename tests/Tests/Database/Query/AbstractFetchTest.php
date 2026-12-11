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

use Omega\Collection\Collection;
use Omega\Database\ConnectionInterface;
use Omega\Database\Query\AbstractFetch;
use Omega\Database\Query\Bind;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Database\Query\Fixtures\ConcreteFetch;
use Tests\TestCase;

#[CoversClass(AbstractFetch::class)]
final class AbstractFetchTest extends TestCase
{
    public function testGetReturnsACollectionOfRows(): void
    {
        $rows = [['id' => 1, 'name' => 'Ada']];

        $pdo = $this->createStub(ConnectionInterface::class);
        $pdo->method('resultset')->willReturn($rows);

        $fetch      = new ConcreteFetch($pdo, 'SELECT * FROM users');
        $collection = $fetch->get();

        $this->assertInstanceOf(Collection::class, $collection);
        $this->assertSame($rows, $collection->all());
    }

    public function testGetReturnsAnEmptyCollectionOnFailure(): void
    {
        $pdo = $this->createStub(ConnectionInterface::class);
        $pdo->method('resultset')->willReturn(false);

        $fetch      = new ConcreteFetch($pdo, 'SELECT * FROM users');
        $collection = $fetch->get();

        $this->assertInstanceOf(Collection::class, $collection);
        $this->assertSame([], $collection->all());
    }

    public function testSingleReturnsTheRow(): void
    {
        $row = ['id' => 1, 'name' => 'Ada'];

        $pdo = $this->createStub(ConnectionInterface::class);
        $pdo->method('single')->willReturn($row);

        $fetch = new ConcreteFetch($pdo, 'SELECT * FROM users');

        $this->assertSame($row, $fetch->single());
    }

    public function testSingleReturnsAnEmptyArrayWhenNoRowIsFound(): void
    {
        $pdo = $this->createStub(ConnectionInterface::class);
        $pdo->method('single')->willReturn(false);

        $fetch = new ConcreteFetch($pdo, 'SELECT * FROM users');

        $this->assertSame([], $fetch->single());
    }

    public function testSingleBindsParametersThatHaveABindName(): void
    {
        $row = ['id' => 7];

        $pdo = $this->createMock(ConnectionInterface::class);
        $pdo->expects($this->once())
            ->method('query')
            ->with('SELECT * FROM users WHERE id = :id')
        ;
        $pdo->expects($this->once())
            ->method('bind')
            ->with(':id', 7)
        ;
        $pdo->expects($this->once())
            ->method('single')
            ->willReturn($row)
        ;

        $fetch = new ConcreteFetch($pdo, 'SELECT * FROM users WHERE id = :id', [new Bind('id', 7)]);

        $this->assertSame($row, $fetch->single());
    }

    public function testSingleSkipsParametersWithoutABindName(): void
    {
        $row = ['id' => 7];

        $pdo = $this->createMock(ConnectionInterface::class);
        $pdo->expects($this->never())->method('bind');
        $pdo->method('single')->willReturn($row);

        $fetch = new ConcreteFetch($pdo, 'SELECT * FROM users', [new Bind('', 'skipped')]);

        $this->assertSame($row, $fetch->single());
    }

    public function testAllReturnsTheResultSetWithoutBinds(): void
    {
        $rows = [['id' => 1]];

        $pdo = $this->createStub(ConnectionInterface::class);
        $pdo->method('resultset')->willReturn($rows);

        $fetch = new ConcreteFetch($pdo, 'SELECT * FROM users');

        $this->assertSame($rows, $fetch->all());
    }

    public function testAllBindsParametersThatHaveABindName(): void
    {
        $rows = [['id' => 7]];

        $pdo = $this->createMock(ConnectionInterface::class);
        $pdo->expects($this->once())
            ->method('query')
            ->with('SELECT * FROM users WHERE id = :id')
        ;
        $pdo->expects($this->once())
            ->method('bind')
            ->with(':id', 7)
        ;
        $pdo->expects($this->once())
            ->method('resultset')
            ->willReturn($rows)
        ;

        $fetch = new ConcreteFetch($pdo, 'SELECT * FROM users WHERE id = :id', [new Bind('id', 7)]);

        $this->assertSame($rows, $fetch->all());
    }

    public function testAllSkipsParametersWithoutABindName(): void
    {
        $rows = [['id' => 7]];

        $pdo = $this->createMock(ConnectionInterface::class);
        $pdo->expects($this->never())->method('bind');
        $pdo->method('resultset')->willReturn($rows);

        $fetch = new ConcreteFetch($pdo, 'SELECT * FROM users', [new Bind('', 'skipped')]);

        $this->assertSame($rows, $fetch->all());
    }
}
