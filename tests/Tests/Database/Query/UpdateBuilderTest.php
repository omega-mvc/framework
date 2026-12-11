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
use Omega\Database\Query\Join\InnerJoin;
use Omega\Database\Query\Select;
use Omega\Database\Query\Update;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Update::class)]
final class UpdateBuilderTest extends TestCase
{
    private ConnectionInterface $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->createStub(ConnectionInterface::class);
    }

    public function testItCastsToTheCompiledUpdateStatement(): void
    {
        $update = (new Update('users', $this->connection))->value('name', 'bob');

        $this->assertSame('UPDATE users SET name = :bind_name', $update->__toString());
        $this->assertSame('UPDATE users SET name = :bind_name', (string) $update);
    }

    public function testItSetsMultipleValues(): void
    {
        $update = (new Update('users', $this->connection))->values([
            'name' => 'bob',
            'age'  => 30,
        ]);

        $this->assertSame(
            'UPDATE users SET name = :bind_name, age = :bind_age',
            (string) $update
        );
    }

    public function testItBuildsAnEmptySetterWhenNoValuesAreGiven(): void
    {
        $update = (new Update('users', $this->connection))->values([]);

        $this->assertSame('UPDATE users SET ', (string) $update);
    }

    public function testItAppendsAJoinToTheStatement(): void
    {
        $update = (new Update('users', $this->connection))->value('name', 'bob');

        $this->assertSame($update, $update->join(InnerJoin::ref('orders', 'id', 'user_id')));
        $this->assertSame(
            'UPDATE users INNER JOIN orders ON users.id = orders.user_id SET name = :bind_name',
            (string) $update
        );
    }

    public function testItInheritsBindsFromAJoinedSubQuery(): void
    {
        $select = new Select('logs', ['*'], $this->connection);
        $select->equal('level', 'error');

        $update = (new Update('users', $this->connection))->value('name', 'bob');
        $update->join(InnerJoin::ref(new InnerQuery($select, 'l'), 'id', 'user_id'));

        $this->assertCount(2, $update->getBinds());
        $this->assertStringContainsString('INNER JOIN (SELECT', (string) $update);
    }

    public function testItBuildsAWhereClauseAndIgnoresRawBindsInTheSetter(): void
    {
        $update = (new Update('users', $this->connection))
            ->value('name', 'bob')
            ->where('id < :id', [[':id', 5]]);

        $this->assertSame(
            'UPDATE users SET name = :bind_name WHERE id < :id',
            (string) $update
        );
    }
}
