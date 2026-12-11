<?php

declare(strict_types=1);

namespace Tests\Database\Seeder\Fixtures;

use Omega\Database\ConnectionInterface;
use Omega\Database\Seeder\AbstractSeeder;

final class RecordingSeeder extends AbstractSeeder
{
    public static ?ConnectionInterface $connection = null;

    public static int $runs = 0;

    public function run(): void
    {
        self::$connection = $this->pdo;
        self::$runs++;
    }

    public function connection(): ConnectionInterface
    {
        return $this->pdo;
    }
}
