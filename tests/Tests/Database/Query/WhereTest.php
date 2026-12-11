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

use Omega\Database\Query\Where;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Where::class)]
final class WhereTest extends TestCase
{
    public function testItIsEmptyWhenNewlyCreated(): void
    {
        $where = new Where('users');

        $this->assertTrue($where->isEmpty());
    }

    public function testItIsNotEmptyWhenItHasBinds(): void
    {
        $where = new Where('users');

        $where->equal('active', true);

        $this->assertFalse($where->isEmpty());
    }

    public function testItIsNotEmptyWhenItHasRawWhereConditions(): void
    {
        $where = new Where('users');

        $where->where('users.active = 1');

        $this->assertFalse($where->isEmpty());
    }

    public function testItIsNotEmptyWhenItIsNotInStrictMode(): void
    {
        $where = new Where('users');

        $where->strictMode(false);

        $this->assertFalse($where->isEmpty());
    }

    public function testItFlushesAllStoredState(): void
    {
        $where = new Where('users');

        $where->equal('active', true)
            ->where('users.deleted = 0')
            ->strictMode(false);

        $this->assertFalse($where->isEmpty());

        $where->flush();

        $this->assertSame(
            [
                'binds'    => [],
                'where'    => [],
                'filters'  => [],
                'isStrict' => true,
            ],
            $where->get()
        );
        $this->assertTrue($where->isEmpty());
    }
}
