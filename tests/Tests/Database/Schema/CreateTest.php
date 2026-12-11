<?php

declare(strict_types=1);

namespace Tests\Database\Schema;

use Omega\Database\Schema\Create;
use Omega\Database\Schema\DB\Create as DBCreate;
use Omega\Database\Schema\SchemaConnection;
use Omega\Database\Schema\Table\Create as TableCreate;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Create::class)]
final class CreateTest extends TestCase
{
    public function testItBuildsATableUsingTheConnectionDatabase(): void
    {
        $pdo = $this->createStub(SchemaConnection::class);
        $pdo->method('getDatabase')->willReturn('testing_db');

        $create = new Create($pdo);
        $table  = $create->table('users');

        $this->assertInstanceOf(TableCreate::class, $table);
        $this->assertSame('CREATE TABLE testing_db.users ( )', (string) $table);
    }

    public function testItBuildsATableUsingAnExplicitDatabase(): void
    {
        $pdo = $this->createStub(SchemaConnection::class);

        $create = new Create($pdo, 'app_db');
        $table  = $create->table('users');

        $this->assertInstanceOf(TableCreate::class, $table);
        $this->assertSame('CREATE TABLE app_db.users ( )', (string) $table);
    }

    public function testItCreatesADatabase(): void
    {
        $pdo = $this->createStub(SchemaConnection::class);

        $create   = new Create($pdo, 'app_db');
        $database = $create->database('other_db');

        $this->assertInstanceOf(DBCreate::class, $database);
        $this->assertSame('CREATE DATABASE other_db;', (string) $database);
    }
}
