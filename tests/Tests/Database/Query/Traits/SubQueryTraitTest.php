<?php

/**
 * Part of Omega - Tests\Database\Query\Traits Package.
 *
 * @link      https://omega-mvc.github.io
 * @author    Adriano Giovannini <agisoftt@gmail.com>
 * @copyright Copyright (c) 2025 - 2026 Adriano Giovannini (https://omega-mvc.github.io)
 * @license   https://www.gnu.org/licenses/gpl-3.0-standalone.html     GPL-3.0-or-later
 * @version   2.0.0
 */

declare(strict_types=1);

namespace Tests\Database\Query\Traits;

use Omega\Database\ConnectionInterface;
use Omega\Database\Query\Select;
use Omega\Database\Query\Traits\SubQueryTrait;
use Omega\Database\Query\Where;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use Tests\TestCase;

#[CoversClass(Where::class)]
#[CoversTrait(SubQueryTrait::class)]
final class SubQueryTraitTest extends TestCase
{
    public function testItAddsAComparisonSubqueryCondition(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->whereCompare('users.id', '=', $this->subquery()));

        $state = $where->get();

        $this->assertSame([$this->expected('users.id =')], $state['where']);
        $this->assertCount(1, $state['binds']);
        $this->assertSame(':status', $state['binds'][0]->getBind());
        $this->assertSame('paid', $state['binds'][0]->getValue());
    }

    public function testItAddsAnEqualSubqueryCondition(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->whereEqual('users.id', $this->subquery()));

        $this->assertSame([$this->expected('users.id =')], $where->get()['where']);
    }

    public function testItAddsALikeSubqueryCondition(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->whereLike('users.name', $this->subquery()));

        $this->assertSame([$this->expected('users.name LIKE')], $where->get()['where']);
    }

    public function testItAddsAnExistsSubqueryCondition(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->whereExist($this->subquery()));

        $this->assertSame([$this->expected('EXISTS')], $where->get()['where']);
    }

    public function testItAddsANotExistsSubqueryCondition(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->whereNotExist($this->subquery()));

        $this->assertSame([$this->expected('NOT EXISTS')], $where->get()['where']);
    }

    public function testItAddsAnInSubqueryCondition(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->whereIn('users.id', $this->subquery()));

        $this->assertSame([$this->expected('users.id IN')], $where->get()['where']);
    }

    public function testItAddsARawSubqueryClause(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->whereClause('user =', $this->subquery()));

        $this->assertSame([$this->expected('user =')], $where->get()['where']);
    }

    public function testItMergesAllSubqueryBinds(): void
    {
        $where = new Where('users');
        $sub   = (new Select('orders', ['user_id'], $this->createStub(ConnectionInterface::class)))
            ->equal('status', 'paid')
            ->equal('type', 'online');

        $where->whereIn('users.id', $sub);

        $state = $where->get();

        $this->assertCount(2, $state['binds']);
        $this->assertSame(':status', $state['binds'][0]->getBind());
        $this->assertSame('paid', $state['binds'][0]->getValue());
        $this->assertSame(':type', $state['binds'][1]->getBind());
        $this->assertSame('online', $state['binds'][1]->getValue());
    }

    private function subquery(): Select
    {
        return (new Select('orders', ['user_id'], $this->createStub(ConnectionInterface::class)))
            ->equal('status', 'paid');
    }

    private function expected(string $clause): string
    {
        return $clause . ' ( SELECT user_id FROM orders WHERE ( (orders.status = :status) ) )';
    }
}
