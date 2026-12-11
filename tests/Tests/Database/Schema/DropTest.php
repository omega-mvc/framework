<?php

declare(strict_types=1);

namespace Tests\Database\Schema;

use Omega\Database\Schema\DB\Drop as DBDrop;
use Omega\Database\Schema\Drop;
use Omega\Database\Schema\SchemaConnection;
use Omega\Database\Schema\Table\Drop as TableDrop;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Drop::class)]
final class DropTest extends TestCase
{
    public function testItDropsADatabase(): void
    {
        $pdo = $this->createStub(SchemaConnection::class);

        $drop = new Drop($pdo, 'testing_db');

        $this->assertInstanceOf(DBDrop::class, $drop->database('other_db'));
        $this->assertSame('DROP DATABASE other_db;', (string) $drop->database('other_db'));
    }

    public function testItDropsATableUsingAnExplicitDatabase(): void
    {
        $pdo = $this->createStub(SchemaConnection::class);

        $drop  = new Drop($pdo, 'testing_db');
        $table = $drop->table('other_db.users');

        $this->assertInstanceOf(TableDrop::class, $table);
        $this->assertSame('DROP TABLE other_db.users;', (string) $table);
    }

    public function testItUsesTheConnectionDatabaseWhenTheDatabasePartIsEmpty(): void
    {
        $pdo = $this->createStub(SchemaConnection::class);

        $drop = new Drop($pdo, 'testing_db');

        $this->assertSame('DROP TABLE testing_db.users;', (string) $drop->table('.users'));
    }

    public function testItUsesTheWholeNameWhenTheTablePartIsEmpty(): void
    {
        $pdo = $this->createStub(SchemaConnection::class);

        $drop = new Drop($pdo, 'testing_db');

        $this->assertSame('DROP TABLE other_db.other_db.;', (string) $drop->table('other_db.'));
    }
}
