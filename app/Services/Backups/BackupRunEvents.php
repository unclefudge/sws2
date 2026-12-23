<?php

namespace App\Services\Backups;

use Spatie\Backup\Events\BackupHasFailed;
use Spatie\Backup\Events\CleanupHasFailed;

class BackupRunEvents
{
    public static bool $active = false;
    public static bool $failed = false;

    public function handle(BackupHasFailed|CleanupHasFailed $event): void
    {
        if (self::$active) {
            self::$failed = true;
        }
    }
}
