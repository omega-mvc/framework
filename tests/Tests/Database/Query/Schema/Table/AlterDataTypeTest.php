<?php

declare(strict_types=1);

namespace Tests\Database\Query\Schema\Table;

use Omega\Database\Schema\Table\Attributes\Alter\Constraint;
use Omega\Database\Schema\Table\Attributes\Alter\DataType;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

#[CoversClass(DataType::class)]
#[CoversClass(Constraint::class)]
final class AlterDataTypeTest extends TestCase
{
    public function testItBuildsIntegerAlterTypes(): void
    {
        $type = new DataType('tiny_col');
        $type->tinyint();
        $this->assertSame('tiny_col tinyint', (string) $type);

        $type = new DataType('tiny_col_len');
        $type->tinyint(3);
        $this->assertSame('tiny_col_len tinyint(3)', (string) $type);

        $type = new DataType('small_col');
        $type->smallint();
        $this->assertSame('small_col smallint', (string) $type);

        $type = new DataType('small_col_len');
        $type->smallint(5);
        $this->assertSame('small_col_len smallint(5)', (string) $type);

        $type = new DataType('big_col');
        $type->bigint();
        $this->assertSame('big_col bigint', (string) $type);

        $type = new DataType('big_col_len');
        $type->bigint(20);
        $this->assertSame('big_col_len bigint(20)', (string) $type);
    }

    public function testItBuildsFloatingAndDateTimeAlterTypes(): void
    {
        $type = new DataType('float_col');
        $type->float();
        $this->assertSame('float_col float', (string) $type);

        $type = new DataType('float_col_len');
        $type->float(8);
        $this->assertSame('float_col_len float(8)', (string) $type);

        $type = new DataType('time_col');
        $type->time();
        $this->assertSame('time_col time', (string) $type);

        $type = new DataType('time_col_len');
        $type->time(4);
        $this->assertSame('time_col_len time(4)', (string) $type);

        $type = new DataType('timestamp_col');
        $type->timestamp();
        $this->assertSame('timestamp_col timestamp', (string) $type);

        $type = new DataType('timestamp_col_len');
        $type->timestamp(6);
        $this->assertSame('timestamp_col_len timestamp(6)', (string) $type);

        $type = new DataType('date_col');
        $type->date();
        $this->assertSame('date_col date', (string) $type);
    }

    public function testItBuildsStringAlterTypes(): void
    {
        $type = new DataType('varchar_col');
        $type->varchar();
        $this->assertSame('varchar_col varchar', (string) $type);

        $type = new DataType('varchar_col_len');
        $type->varchar(100);
        $this->assertSame('varchar_col_len varchar(100)', (string) $type);

        $type = new DataType('text_col');
        $type->text();
        $this->assertSame('text_col text', (string) $type);

        $type = new DataType('text_col_len');
        $type->text(65535);
        $this->assertSame('text_col_len text(65535)', (string) $type);

        $type = new DataType('blob_col');
        $type->blob();
        $this->assertSame('blob_col blob', (string) $type);

        $type = new DataType('blob_col_len');
        $type->blob(65535);
        $this->assertSame('blob_col_len blob(65535)', (string) $type);
    }

    public function testItBuildsEnumAlterTypes(): void
    {
        $type = new DataType('status');
        $type->enum(['draft', 'published']);
        $this->assertSame("status ENUM ('draft', 'published')", (string) $type);
    }

    public function testItSupportsAlterSpecificOverrides(): void
    {
        $type = new DataType('uuid');
        $type->first();
        $this->assertSame('uuid FIRST', (string) $type);

        $type = new DataType('uuid');
        $type->after('id');
        $this->assertSame('uuid AFTER id', (string) $type);

        $type       = new DataType('uuid');
        $constraint = $type->int();

        $this->assertSame($constraint, $constraint->raw('AUTO_INCREMENT'));
        $this->assertSame('uuid int AUTO_INCREMENT', (string) $type);
    }
}
