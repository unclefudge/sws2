<?php

namespace App\Console\Commands;

use App\Services\Backups\BackupRuns;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class SystemBackup extends Command
{
    protected $signature = 'sws:backup {action : backup, cleanup, health or monitor}';
    protected $description = 'Run an audited SafeWorksite backup operation';

    public function handle(BackupRuns $runs): int
    {
        if ($this->argument('action') === 'health') {
            app(\App\Services\Backups\BackupArchives::class)->requireProduction();
            return $this->call('backup:monitor', ['--no-interaction' => true]);
        }
        if ($this->argument('action') === 'monitor') {
            app(\App\Services\Backups\BackupArchives::class)->requireProduction();
            if (Schema::hasTable('system_backup_runs')) {
                $runs->monitor();
            }
            return self::SUCCESS;
        }

        app(\App\Services\Backups\BackupArchives::class)->requireProduction();
        // During deployment the cron may fire before migrate finishes. Keep
        // the established nightly backup operational in that narrow window.
        if (!Schema::hasTable('system_backup_runs')) {
            $command = match ($this->argument('action')) {
                'backup' => 'backup:run',
                'cleanup' => 'backup:clean',
                default => null,
            };
            if ($command !== null) {
                return $this->call($command, ['--no-interaction' => true]);
            }
        }
        return $runs->scheduled($this->argument('action')) ? self::SUCCESS : self::FAILURE;
    }
}
