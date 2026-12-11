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
use Omega\Database\Query\Delete;
use Omega\Database\Query\InnerQuery;
use Omega\Database\Query\Join\InnerJoin;
use Omega\Database\Query\Select;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Delete::class)]
final class DeleteBuilderTest extends TestCase
{
    private ConnectionInterface $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->createStub(ConnectionInterface::class);
    }

    public function testItCastsToTheCompiledDeleteStatement(): void
    {
        $delete = new Delete('users', $this->connection);

        $this->assertSame('DELETE FROM users ', $delete->__toString());
        $this->assertSame('DELETE FROM users ', (string) $delete);
    }

    public function testItSetsAnAliasAndTargetsItInTheStatement(): void
    {
        $delete = new Delete('users', $this->connection);

        $this->assertSame($delete, $delete->alias('u'));
        $this->assertSame('DELETE u FROM users AS u ', (string) $delete);
    }

    public function testItAppendsAJoinToTheStatement(): void
    {
        $delete = new Delete('users', $this->connection);

        $this->assertSame($delete, $delete->join(InnerJoin::ref('orders', 'id', 'user_id')));
        $this->assertSame(
            'DELETE FROM users INNER JOIN orders ON users.id = orders.user_id',
            (string) $delete
        );
    }

    public function testItUsesTheAliasAsTheJoinMasterTable(): void
    {
        $delete = (new Delete('users', $this->connection))->alias('u');

        $delete->join(InnerJoin::ref('orders', 'id', 'user_id'));

        $this->assertSame(
            'DELETE u FROM users AS u INNER JOIN orders ON u.id = orders.user_id',
            (string) $delete
        );
    }

    public function testItInheritsBindsFromAJoinedSubQuery(): void
    {
        $select = new Select('logs', ['*'], $this->connection);
        $select->equal('level', 'error');

        $delete = new Delete('users', $this->connection);
        $delete->join(InnerJoin::ref(new InnerQuery($select, 'l'), 'id', 'user_id'));

        $this->assertCount(1, $delete->getBinds());
        $this->assertStringContainsString('INNER JOIN (SELECT', (string) $delete);
    }
}
