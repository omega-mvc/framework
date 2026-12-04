<?php

declare(strict_types=1);

namespace Omega\Console\Commands;

use Omega\Console\AbstractCommand;
use Omega\Console\Attribute\AsCommand;

use function array_walk;
use function is_string;

#[AsCommand(
    name: 'up',
    description: 'Bring the application out of maintenance mode'
)]
final class MaintenanceUpCommand extends AbstractCommand
{
    public function __invoke(): int
    {
        $storagePath = $this->app->get('path.storage');
        if (!is_string($storagePath)) {
            $this->io->error('The "path.storage" binding must resolve to a string path.');
            return self::FAILURE;
        }

        if (!$this->app->isDownMaintenanceMode()) {
            $this->io->warning('Application is already live.');
            return self::FAILURE;
        }

        $storagePath .= 'app/';

        $files = ['maintenance.php', 'down'];
        $failed = false;
        array_walk($files, function (string $file) use ($storagePath, &$failed): void {
            if ($failed) {
                return;
            }

            if (!$this->removeMaintenanceFile($storagePath . $file)) {
                $failed = true;
            }
        });

        if ($failed) {
            return self::FAILURE;
        }

        $this->io->info('Application is now live.');

        return self::SUCCESS;
    }

    /**
     * Remove a maintenance file when it is present.
     *
     * @param string $path Path of the file to remove.
     * @return bool True when the file is absent or was removed successfully.
     */
    private function removeMaintenanceFile(string $path): bool
    {
        if (!file_exists($path)) {
            return true;
        }

        if (@unlink($path)) {
            return true;
        }

        $this->io->error("Failed to remove the maintenance file '$path'.");
        $this->io->note("Please remove it manually at: $path");

        return false;
    }
}
