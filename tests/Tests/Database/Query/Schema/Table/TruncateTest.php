<?php

declare(strict_types=1);

namespace Tests\Database\Query\Schema\Table;

use Omega\Database\ConnectionInterface;
use Omega\Database\Schema\SchemaConnection;
use Omega\Database\Schema\Table\Truncate;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(Truncate::class)]
final class TruncateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->pdo       = $this->createStub(ConnectionInterface::class);
        $this->pdoSchema = $this->createStub(SchemaConnection::class);
    }

    public function testItCanGenerateTruncateTable(): void
    {
        $schema = new Truncate('testing_db', 'test', $this->pdoSchema);

        $this->assertEquals(
            'TRUNCATE TABLE testing_db.test;',
            $schema->__toString()
        );
    }

    public function testItCanGenerateTruncateTableIfExists(): void
    {
        $schema = new Truncate('testing_db', 'test', $this->pdoSchema);

        $this->assertEquals(
            'TRUNCATE TABLE IF EXISTS testing_db.test;',
            $schema->ifExists(true)->__toString()
        );
    }

    public function testItCanGenerateTruncateTableIfNotExists(): void
    {
        $schema = new Truncate('testing_db', 'test', $this->pdoSchema);

        $this->assertEquals(
            'TRUNCATE TABLE IF NOT EXISTS testing_db.test;',
            $schema->ifNotExists(true)->__toString()
        );
    }
}
