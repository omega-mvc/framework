<?php

declare(strict_types=1);

namespace Tests\Database\Query\Schema\Table;

use Omega\Database\Schema\Table\Attributes\Constraint;
use Omega\Database\Schema\Table\Attributes\DataType;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(DataType::class)]
final class DataTypeTest extends TestCase
{
    public function testItBuildsIntegerColumnTypes(): void
    {
        $type = new DataType('id');
        $this->assertInstanceOf(Constraint::class, $type->int());
        $this->assertSame('id int', (string) $type);

        $type = new DataType('id_len');
        $type->int(11);
        $this->assertSame('id_len int(11)', (string) $type);

        $type = new DataType('tiny');
        $type->tinyint();
        $this->assertSame('tiny tinyint', (string) $type);

        $type = new DataType('tiny_len');
        $type->tinyint(3);
        $this->assertSame('tiny_len tinyint(3)', (string) $type);

        $type = new DataType('small');
        $type->smallint();
        $this->assertSame('small smallint', (string) $type);

        $type = new DataType('small_len');
        $type->smallint(5);
        $this->assertSame('small_len smallint(5)', (string) $type);

        $type = new DataType('big');
        $type->bigint();
        $this->assertSame('big bigint', (string) $type);

        $type = new DataType('big_len');
        $type->bigint(20);
        $this->assertSame('big_len bigint(20)', (string) $type);
    }

    public function testItBuildsFloatingPointColumnTypes(): void
    {
        $type = new DataType('ratio');
        $type->float();
        $this->assertSame('ratio float', (string) $type);

        $type = new DataType('ratio_len');
        $type->float(8);
        $this->assertSame('ratio_len float(8)', (string) $type);

        $type = new DataType('amount');
        $type->decimal();
        $this->assertSame('amount decimal(10, 2)', (string) $type);

        $type = new DataType('amount_custom');
        $type->decimal(8, 3);
        $this->assertSame('amount_custom decimal(8, 3)', (string) $type);

        $type = new DataType('precise');
        $type->double();
        $this->assertSame('precise double(10, 2)', (string) $type);

        $type = new DataType('precise_custom');
        $type->double(12, 4);
        $this->assertSame('precise_custom double(12, 4)', (string) $type);
    }

    public function testItBuildsBooleanColumnType(): void
    {
        $type = new DataType('active');
        $type->boolean();
        $this->assertSame('active boolean', (string) $type);
    }

    public function testItBuildsDateTimeColumnTypes(): void
    {
        $type = new DataType('start_at');
        $type->time();
        $this->assertSame('start_at time', (string) $type);

        $type = new DataType('start_at_len');
        $type->time(4);
        $this->assertSame('start_at_len time(4)', (string) $type);

        $type = new DataType('created_at');
        $type->timestamp();
        $this->assertSame('created_at timestamp', (string) $type);

        $type = new DataType('created_at_len');
        $type->timestamp(6);
        $this->assertSame('created_at_len timestamp(6)', (string) $type);

        $type = new DataType('birth_date');
        $type->date();
        $this->assertSame('birth_date date', (string) $type);

        $type = new DataType('updated_at');
        $type->datetime();
        $this->assertSame('updated_at datetime', (string) $type);

        $type = new DataType('graduation');
        $type->year();
        $this->assertSame('graduation year', (string) $type);
    }

    public function testItBuildsStringColumnTypes(): void
    {
        $type = new DataType('code');
        $type->char();
        $this->assertSame('code char(255)', (string) $type);

        $type = new DataType('code_len');
        $type->char(10);
        $this->assertSame('code_len char(10)', (string) $type);

        $type = new DataType('name');
        $type->varchar();
        $this->assertSame('name varchar', (string) $type);

        $type = new DataType('name_len');
        $type->varchar(100);
        $this->assertSame('name_len varchar(100)', (string) $type);

        $type = new DataType('body');
        $type->text();
        $this->assertSame('body text', (string) $type);

        $type = new DataType('body_len');
        $type->text(65535);
        $this->assertSame('body_len text(65535)', (string) $type);

        $type = new DataType('payload');
        $type->blob();
        $this->assertSame('payload blob', (string) $type);

        $type = new DataType('payload_len');
        $type->blob(65535);
        $this->assertSame('payload_len blob(65535)', (string) $type);

        $type = new DataType('metadata');
        $type->json();
        $this->assertSame('metadata json', (string) $type);
    }

    public function testItBuildsEnumColumnType(): void
    {
        $type = new DataType('status');
        $type->enum(['draft', 'published']);
        $this->assertSame("status ENUM ('draft', 'published')", (string) $type);
    }
}
