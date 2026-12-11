<?php

declare(strict_types=1);

namespace Tests\Database\Query\Schema\Table;

use Exception;
use InvalidArgumentException;
use Omega\Database\Schema\Table\Attributes\Constraint;
use PHPUnit\Framework\Attributes\CoversClass;
use Tests\TestCase;

use function str_repeat;

#[CoversClass(Constraint::class)]
final class ConstraintTest extends TestCase
{
    public function testItEnablesAndDisablesAutoIncrement(): void
    {
        $constraint = new Constraint('int');

        $this->assertSame($constraint, $constraint->autoIncrement());
        $this->assertSame('int AUTO_INCREMENT', (string) $constraint);

        $constraint = new Constraint('int');
        $constraint->autoIncrement(false);

        $this->assertSame('int', (string) $constraint);
    }

    public function testIncrementAliasControlsAutoIncrement(): void
    {
        $constraint = new Constraint('bigint(20)');

        $this->assertSame($constraint, $constraint->increment(true));
        $this->assertSame('bigint(20) AUTO_INCREMENT', (string) $constraint);

        $constraint = new Constraint('bigint(20)');
        $constraint->increment(false);

        $this->assertSame('bigint(20)', (string) $constraint);
    }

    public function testItAppendsRawSql(): void
    {
        $constraint = new Constraint('int');

        $this->assertSame($constraint, $constraint->raw('AUTO_INCREMENT'));
        $this->assertSame('int AUTO_INCREMENT', (string) $constraint);
    }

    public function testUnsignedAcceptsIntegerTypes(): void
    {
        $constraint = new Constraint('int(11)');

        $this->assertSame($constraint, $constraint->unsigned());
        $this->assertSame('int(11) UNSIGNED', (string) $constraint);
    }

    public function testUnsignedRejectsNonIntegerTypes(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Cant use UNSIGNED not integer datatype.');

        (new Constraint('varchar(255)'))->unsigned();
    }

    public function testCommentIgnoresBlankValues(): void
    {
        $constraint = new Constraint('varchar(255)');

        $this->assertSame($constraint, $constraint->comment('   '));
        $this->assertSame('varchar(255)', (string) $constraint);
    }

    public function testCommentStoresAnEscapedComment(): void
    {
        $constraint = new Constraint('varchar(255)');

        $this->assertSame($constraint, $constraint->comment("owner's name"));
        $this->assertSame("varchar(255) COMMENT 'owner''s name'", (string) $constraint);
    }

    public function testCommentAcceptsTheMaximumLength(): void
    {
        $constraint = new Constraint('varchar(255)');

        $constraint->comment(str_repeat('a', 1024));

        $this->assertSame('varchar(255) COMMENT \'' . str_repeat('a', 1024) . '\'', (string) $constraint);
    }

    public function testCommentRejectsTooLongValues(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Comment too long (max 1024 chracters).');

        (new Constraint('varchar(255)'))->comment(str_repeat('a', 1025));
    }
}
