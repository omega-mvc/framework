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
use Omega\Database\Query\InnerQuery;
use Omega\Database\Query\Select;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(InnerQuery::class)]
final class InnerQueryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo       = $this->createStub(ConnectionInterface::class);
    }

    public function testItRepresentsAPlainTableReference(): void
    {
        $inner = new InnerQuery(table: 'users');

        $this->assertFalse($inner->isSubQuery());
        $this->assertSame('users', $inner->getAlias());
        $this->assertSame([], $inner->getBind());
        $this->assertSame('users', (string) $inner);
    }

    public function testItRepresentsASubQueryAndExposesItsBinds(): void
    {
        $select = new Select('orders', ['user_id'], $this->pdo);
        $select->equal('status', 'paid');

        $inner = new InnerQuery($select, 'orders');

        $this->assertTrue($inner->isSubQuery());
        $this->assertSame('orders', $inner->getAlias());
        $this->assertSame(
            '(SELECT user_id FROM orders WHERE ( (orders.status = :status) )) AS orders',
            (string) $inner
        );

        $binds = $inner->getBind();

        $this->assertCount(1, $binds);
        $this->assertSame(':status', $binds[0]->getBind());
        $this->assertSame('paid', $binds[0]->getValue());
    }
}
