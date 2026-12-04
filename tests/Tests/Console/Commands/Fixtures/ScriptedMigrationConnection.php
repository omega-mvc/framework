<?php

declare(strict_types=1);

namespace Tests\Console\Commands\Fixtures;

/**
 * Scripted connection exposing a configurable affected-row count.
 */
final class ScriptedMigrationConnection extends ScriptedConnection
{
    public int $affectedRows = 1;

    public function rowCount(): int
    {
        return $this->affectedRows;
    }
}
