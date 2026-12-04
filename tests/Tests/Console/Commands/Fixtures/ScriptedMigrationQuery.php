<?php

declare(strict_types=1);

namespace Tests\Console\Commands\Fixtures;

use Omega\Database\Schema\Query;
use RuntimeException;

/**
 * Scripted schema query used to drive success and failure branches.
 */
final class ScriptedMigrationQuery extends Query
{
    public static bool $fail = false;

    public static string $message = 'migration failure';

    /** @var list<string> */
    public static array $executions = [];

    public function __construct(private readonly string $sql = 'SELECT 1')
    {
    }

    public static function reset(): void
    {
        self::$fail = false;
        self::$message = 'migration failure';
        self::$executions = [];
    }

    protected function builder(): string
    {
        return $this->sql;
    }

    public function execute(): bool
    {
        self::$executions[] = $this->sql;

        if (self::$fail) {
            throw new RuntimeException(self::$message);
        }

        return true;
    }
}
