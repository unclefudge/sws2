<?php

namespace App\Jobs;

use App\Services\Backups\BackupArchives;
use App\Services\Backups\BackupRuns;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

class RunSystemBackup implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 240;
    public bool $failOnTimeout = true;

    public function __construct(public int $runId) {}

    public function handle(BackupRuns $runs): void
    {
        $runs->execute($this->runId);
    }

    public function failed(?Throwable $exception): void
    {
        if (app(BackupArchives::class)->enabled()) {
            app(BackupRuns::class)->fail($this->runId, 'Queue worker failed or timed out. See Laravel logs.');
        }
    }
}
