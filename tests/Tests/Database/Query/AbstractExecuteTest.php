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

use Omega\Database\ConnectionInterface;
use Omega\Database\Query\AbstractExecute;
use Omega\Database\Query\Bind;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\Database\Query\Fixtures\ConcreteExecute;
use Tests\TestCase;

#[CoversClass(AbstractExecute::class)]
final class AbstractExecuteTest extends TestCase
{
    public function testItReturnsFalseWhenTheQueryIsEmpty(): void
    {
        $pdo     = $this->createStub(ConnectionInterface::class);
        $execute = new ConcreteExecute($pdo);

        $this->assertFalse($execute->execute());
    }

    public function testItExecutesAQueryWithoutBinds(): void
    {
        $pdo = $this->createStub(ConnectionInterface::class);
        $pdo->method('rowCount')->willReturn(1);

        $execute = new ConcreteExecute($pdo, 'DELETE FROM users');

        $this->assertTrue($execute->execute());
    }

    public function testItBindsParametersAndReturnsWhetherRowsWereAffected(): void
    {
        $pdo = $this->createMock(ConnectionInterface::class);
        $pdo->expects($this->once())
            ->method('query')
            ->with('DELETE FROM users WHERE id = :id')
        ;
        $pdo->expects($this->once())
            ->method('bind')
            ->with(':id', 7)
        ;
        $pdo->expects($this->once())->method('execute');
        $pdo->method('rowCount')->willReturn(0);

        $execute = new ConcreteExecute(
            $pdo,
            'DELETE FROM users WHERE id = :id',
            [new Bind('id', 7), new Bind('', 'skipped')]
        );

        $this->assertFalse($execute->execute());
    }
}
