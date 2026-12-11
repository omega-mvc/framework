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
use Omega\Database\Query\Insert;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Insert::class)]
final class InsertBuilderTest extends TestCase
{
    private ConnectionInterface $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->createStub(ConnectionInterface::class);
    }

    public function testItCastsToTheCompiledInsertStatement(): void
    {
        $insert = (new Insert('test', $this->connection))->value('a', 1);

        $this->assertSame('INSERT INTO test (a) VALUES (:bind_a)', $insert->__toString());
        $this->assertSame('INSERT INTO test (a) VALUES (:bind_a)', (string) $insert);
    }

    public function testItBindsTheQueryParameters(): void
    {
        $insert = (new Insert('test', $this->connection))->value('a', 1);

        $this->assertSame('INSERT INTO test (a) VALUES (1)', $insert->queryBind());
    }

    public function testItAddsMultipleValues(): void
    {
        $insert = (new Insert('test', $this->connection))->values([
            'a' => 'b',
            'c' => 'd',
            'e' => 'f',
        ]);

        $this->assertSame(
            'INSERT INTO test (a, c, e) VALUES (:bind_a, :bind_c, :bind_e)',
            (string) $insert
        );
        $this->assertSame(
            "INSERT INTO test (a, c, e) VALUES ('b', 'd', 'f')",
            $insert->queryBind()
        );
    }

    public function testItDoesNothingWhenValuesAreEmpty(): void
    {
        $insert = (new Insert('test', $this->connection))->values([]);

        $this->assertSame('INSERT INTO test () VALUES', (string) $insert);
    }

    public function testItAddsMultipleRows(): void
    {
        $insert = (new Insert('test', $this->connection))->rows([
            [
                'a' => 'b',
                'c' => 'd',
                'e' => 'f',
            ], [
                'a' => 'b',
                'c' => 'd',
                'e' => 'f',
            ],
        ]);

        $this->assertSame(
            'INSERT INTO test (a, c, e) VALUES (:bind_0_a, :bind_0_c, :bind_0_e), (:bind_1_a, :bind_1_c, :bind_1_e)',
            (string) $insert
        );
        $this->assertSame(
            "INSERT INTO test (a, c, e) VALUES ('b', 'd', 'f'), ('b', 'd', 'f')",
            $insert->queryBind()
        );
    }

    public function testItAddsASingleRowWithASingleColumn(): void
    {
        $insert = (new Insert('test', $this->connection))->rows([
            ['a' => 'b'],
        ]);

        $this->assertSame('INSERT INTO test (a) VALUES (:bind_0_a)', (string) $insert);
    }

    public function testItAddsASingleRowWithMultipleColumns(): void
    {
        $insert = (new Insert('test', $this->connection))->rows([
            ['a' => 'b', 'c' => 'd'],
        ]);

        $this->assertSame(
            'INSERT INTO test (a, c) VALUES (:bind_0_a, :bind_0_c)',
            (string) $insert
        );
    }

    public function testItAddsMultipleRowsWithASingleColumn(): void
    {
        $insert = (new Insert('test', $this->connection))->rows([
            ['a' => 'b'],
            ['a' => 'c'],
        ]);

        $this->assertSame(
            'INSERT INTO test (a) VALUES (:bind_0_a), (:bind_1_a)',
            (string) $insert
        );
    }

    public function testItDoesNothingWhenRowsAreEmpty(): void
    {
        $insert = (new Insert('test', $this->connection))->rows([]);

        $this->assertSame('INSERT INTO test () VALUES', (string) $insert);
    }

    public function testItSkipsARowWithoutValues(): void
    {
        $insert = (new Insert('test', $this->connection))->rows([[]]);

        $this->assertSame('INSERT INTO test () VALUES', (string) $insert);
    }

    public function testItAddsAOnDuplicateKeyUpdateWithTheDefaultValue(): void
    {
        $insert = (new Insert('test', $this->connection))
            ->value('a', 1)
            ->on('a')
        ;

        $this->assertSame(
            'INSERT INTO test (a) VALUES (:bind_a) ON DUPLICATE KEY UPDATE a = VALUES(a)',
            (string) $insert
        );
        $this->assertSame(
            'INSERT INTO test (a) VALUES (1) ON DUPLICATE KEY UPDATE a = VALUES(a)',
            $insert->queryBind()
        );
    }

    public function testItAddsAOnDuplicateKeyUpdateWithAnExplicitValue(): void
    {
        $insert = (new Insert('test', $this->connection))
            ->value('a', 1)
            ->on('a', 'b')
        ;

        $this->assertSame(
            'INSERT INTO test (a) VALUES (:bind_a) ON DUPLICATE KEY UPDATE a = b',
            (string) $insert
        );
    }

    public function testItAddsMultipleOnDuplicateKeyUpdates(): void
    {
        $insert = (new Insert('test', $this->connection))
            ->value('a', 1)
            ->on('a')
            ->on('b', 'c')
        ;

        $this->assertSame(
            'INSERT INTO test (a) VALUES (:bind_a) ON DUPLICATE KEY UPDATE a = VALUES(a), b = c',
            (string) $insert
        );
    }

    public function testItBuildsAnInsertWithoutAnyValues(): void
    {
        $insert = new Insert('test', $this->connection);

        $this->assertSame('INSERT INTO test () VALUES', (string) $insert);
    }
}
