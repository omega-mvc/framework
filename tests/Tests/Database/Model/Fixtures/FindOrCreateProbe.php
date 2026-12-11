<?php

declare(strict_types=1);

namespace Tests\Database\Model\Fixtures;

use Tests\Database\Support\User;

/**
 * Test-only model driving the outcome of findOrCreate without a database.
 *
 * @internal
 */
final class FindOrCreateProbe extends User
{
    public static bool $exists  = false;
    public static bool $inserts = true;

    public function isExist(): bool
    {
        return self::$exists;
    }

    public function insert(): bool
    {
        return self::$inserts;
    }
}
