<?php

declare(strict_types=1);

namespace Tests\Database\Schema;

use Omega\Database\Schema\Create;
use Omega\Database\Schema\Drop;
use Omega\Database\Schema\Schema;
use Omega\Database\Schema\SchemaConnection;
use Omega\Database\Schema\Table\Alter;
use Omega\Database\Schema\Table\Create as TableCreate;
use Omega\Database\Schema\Table\Raw;
use Omega\Database\Schema\Table\Truncate;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Schema::class)]
final class SchemaTest extends TestCase
{
    private SchemaConnection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->connection = $this->createStub(SchemaConnection::class);
        $this->connection->method('getDatabase')->willReturn('testing_db');
    }

    public function testItCreatesASchema(): void
    {
        $schema = new Schema($this->connection);

        $this->assertInstanceOf(Create::class, $schema->create());
    }

    public function testItDropsASchema(): void
    {
        $schema = new Schema($this->connection);

        $this->assertInstanceOf(Drop::class, $schema->drop());
    }

    public function testItRefreshesATable(): void
    {
        $schema = new Schema($this->connection);

        $truncate = $schema->refresh('users');

        $this->assertInstanceOf(Truncate::class, $truncate);
        $this->assertSame('TRUNCATE TABLE testing_db.users;', (string) $truncate);
    }

    public function testItRefreshesATableUsingAnExplicitDatabase(): void
    {
        $schema = new Schema($this->connection, 'other_db');

        $this->assertSame('TRUNCATE TABLE other_db.users;', (string) $schema->refresh('users'));
    }

    public function testItDefinesATable(): void
    {
        $schema = new Schema($this->connection);

        $table = $schema->table('users', static function (TableCreate $table): void {
        });

        $this->assertInstanceOf(TableCreate::class, $table);
        $this->assertSame('CREATE TABLE testing_db.users ( )', (string) $table);
    }

    public function testItAltersATable(): void
    {
        $schema = new Schema($this->connection);

        $alter = $schema->alter('users', static function (Alter $alter): void {
        });

        $this->assertInstanceOf(Alter::class, $alter);
        $this->assertSame('ALTER TABLE testing_db.users ;', (string) $alter);
    }

    public function testItRunsARawQuery(): void
    {
        $schema = new Schema($this->connection);

        $raw = $schema->raw('SELECT 1');

        $this->assertInstanceOf(Raw::class, $raw);
        $this->assertSame('SELECT 1', (string) $raw);
    }
}
