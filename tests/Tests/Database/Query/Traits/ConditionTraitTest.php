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

use Omega\Database\Query\Bind;
use Omega\Database\Query\InnerQuery;
use Omega\Database\Query\Traits\ConditionTrait;
use Omega\Database\Query\Where;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use Tests\TestCase;

#[CoversClass(Where::class)]
#[CoversTrait(ConditionTrait::class)]
final class ConditionTraitTest extends TestCase
{
    public function testItAddsAnEqualCondition(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->equal('active', true));

        $state = $where->get();

        $this->assertSame('=', $state['filters']['active']['comparison']);
        $this->assertTrue($state['filters']['active']['value']);
        $this->assertSame('active', $state['filters']['active']['bind']);
        $this->assertSame(':active', $state['binds'][0]->getBind());
        $this->assertTrue($state['binds'][0]->getValue());
    }

    public function testItAddsALikeCondition(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->like('name', '%ada%'));

        $state = $where->get();

        $this->assertSame('LIKE', $state['filters']['name']['comparison']);
        $this->assertSame('%ada%', $state['filters']['name']['value']);
        $this->assertSame(':name', $state['binds'][0]->getBind());
    }

    public function testItAddsAWhereConditionWithoutBinds(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->where('users.active = 1'));

        $state = $where->get();

        $this->assertSame(['users.active = 1'], $state['where']);
        $this->assertSame([], $state['binds']);
    }

    public function testItAddsBindObjectsToAWhereCondition(): void
    {
        $bind  = Bind::set('active', true);
        $where = new Where('users');

        $this->assertSame($where, $where->where('users.active = :active', [$bind]));

        $state = $where->get();

        $this->assertSame(['users.active = :active'], $state['where']);
        $this->assertSame([$bind], $state['binds']);
    }

    public function testItAddsArrayPairsToAWhereCondition(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->where('users.id = :id', [[':id', 5]]));

        $state = $where->get();

        $this->assertSame(['users.id = :id'], $state['where']);
        $this->assertSame(':id', $state['binds'][0]->getBind());
        $this->assertSame(5, $state['binds'][0]->getValue());
    }

    public function testItBuildsABetweenConditionForTheMainTable(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->between('age', 18, 65));

        $state = $where->get();

        $this->assertSame(['(users.age BETWEEN :b_start AND :b_end)'], $state['where']);
        $this->assertCount(2, $state['binds']);
        $this->assertSame(':b_start', $state['binds'][0]->getBind());
        $this->assertSame(18, $state['binds'][0]->getValue());
        $this->assertSame(':b_end', $state['binds'][1]->getBind());
        $this->assertSame(65, $state['binds'][1]->getValue());
    }

    public function testItBuildsABetweenConditionForASubQueryAlias(): void
    {
        $where = new Where('users', new InnerQuery(null, 'active_users'));

        $this->assertSame($where, $where->between('age', 18, 65));

        $this->assertSame(
            ['(active_users.age BETWEEN :b_start AND :b_end)'],
            $where->get()['where']
        );
    }

    public function testItBuildsAnInCondition(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->in('id', [1, 2]));

        $state = $where->get();

        $this->assertSame(['(users.id IN (:in_0, :in_1))'], $state['where']);
        $this->assertCount(2, $state['binds']);
        $this->assertSame(':in_0', $state['binds'][0]->getBind());
        $this->assertSame(1, $state['binds'][0]->getValue());
        $this->assertSame(':in_1', $state['binds'][1]->getBind());
        $this->assertSame(2, $state['binds'][1]->getValue());
    }

    public function testItBuildsAGenericComparison(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->compare('users.age', '>', 18, true));

        $state = $where->get();

        $this->assertSame(18, $state['filters']['users.age']['value']);
        $this->assertSame('>', $state['filters']['users.age']['comparison']);
        $this->assertSame('users__age', $state['filters']['users.age']['bind']);
        $this->assertTrue($state['filters']['users.age'][0]);
        $this->assertSame(':users__age', $state['binds'][0]->getBind());
    }

    public function testItSetsStrictMode(): void
    {
        $where = new Where('users');

        $this->assertSame($where, $where->strictMode(false));

        $this->assertFalse($where->get()['isStrict']);
    }
}
