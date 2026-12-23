<?php

namespace App\Services\Backups;

use App\Jobs\RunSystemBackup;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class BackupRuns
{
    public function __construct(private BackupArchives $archives) {}

    public function query()
    {
        return DB::table('system_backup_runs');
    }

    private function insert(array $fields): int
    {
        return $this->query()->insertGetId($fields + [
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function enqueue(string $action, ?string $archive = null): int
    {
        $this->archives->authorise();
        $this->archives->requireProduction();
        abort_unless(in_array($action, ['backup', 'verify'], true), 422);
        if ($action === 'verify') {
            abort_unless($archive && $this->archives->disk()->exists($this->archives->path($archive)), 404);
        } else {
            $archive = null;
        }

        return Cache::lock('system-backups:enqueue', 30)->block(3, function () use ($action, $archive) {
            if ($this->query()->whereIn('status', ['queued', 'running'])->exists()) {
                throw new BackupOperationException('A backup operation is already queued or running.');
            }
            $id = $this->insert([
                'action' => $action, 'trigger' => 'manual', 'status' => 'queued',
                'archive' => $archive, 'user_id' => auth()->id(),
            ]);
            try {
                RunSystemBackup::dispatch($id)->onConnection('database')->onQueue('default');
            } catch (Throwable $e) {
                $this->fail($id, 'Queue dispatch failed; consult the Laravel log.');
                report($e);
                throw new BackupOperationException('Unable to queue backup operation.');
            }
            return $id;
        });
    }

    public function scheduled(string $action): bool
    {
        $this->archives->requireProduction();
        if (!in_array($action, ['backup', 'cleanup'], true)) {
            throw new BackupOperationException('Unknown scheduled operation.');
        }
        $key = $action.':'.now()->toDateString();
        $created = $this->query()->insertOrIgnore([
            'action' => $action, 'trigger' => 'scheduled', 'status' => 'queued',
            'schedule_key' => $key, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (!$created) {
            return $this->query()->where('schedule_key', $key)->value('status') === 'successful';
        }
        $id = $this->query()->where('schedule_key', $key)->value('id');

        return $this->execute($id);
    }

    public function execute(int $id): bool
    {
        $this->archives->requireProduction();
        // Single-server OS lock shared by cron and queue worker. The OS
        // releases it if the PHP process dies; never unlink the lock file.
        $lock = fopen(storage_path('app/system-backup-operation.lock'), 'c');
        if ($lock === false) {
            $this->fail($id, 'Unable to open backup operation lock.');
            return false;
        }
        $scheduled = $this->query()->where('id', $id)->value('trigger') === 'scheduled';
        $deadline = microtime(true) + ($scheduled ? 120 : 0);
        while (!flock($lock, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $deadline) {
                fclose($lock);
                $this->fail($id, 'Another backup operation is running. No operation was started.');
                return false;
            }
            usleep(250000);
        }
        try {
            if (!$this->query()->where('id', $id)->where('status', 'queued')->update([
                'status' => 'running', 'started_at' => now(), 'updated_at' => now(),
            ])) {
                return false;
            }
            $run = $this->query()->find($id);
            if ($run->action === 'verify') {
                $this->archives->verify($run->archive);
                $message = 'ZIP structure, file CRCs and production SQL dump verified. Not a restore test.';
            } elseif (in_array($run->action, ['backup', 'cleanup'], true)) {
                // Existing Spatie failure notifications stay enabled. Capture the
                // actual exit code, not a guess based on the command output.
                $command = $run->action === 'backup' ? 'backup:run' : 'backup:clean';
                $before = null;
                if ($run->action === 'backup') {
                    try {
                        $before = array_column($this->archives->listing(true)['rows'], 'name');
                    } catch (Throwable $e) {
                        // Do not prevent the existing nightly backup if the
                        // preliminary inventory is temporarily unavailable.
                        report($e);
                    }
                }
                BackupRunEvents::$active = true;
                BackupRunEvents::$failed = false;
                try {
                    $exit = Artisan::call($command, ['--no-interaction' => true]);
                    $eventFailed = BackupRunEvents::$failed;
                } finally {
                    BackupRunEvents::$active = false;
                    BackupRunEvents::$failed = false;
                }
                if ($eventFailed) {
                    throw new BackupOperationException($command.' reported a failure. See Laravel logs.');
                }
                if ($exit !== 0) {
                    throw new BackupOperationException($command.' returned exit code '.$exit.'.');
                }
                if ($run->action === 'backup') {
                    $new = collect($this->archives->listing(true)['rows'])
                        ->first(fn ($row) => $before !== null
                            ? !in_array($row['name'], $before, true)
                            : $row['modified'] >= \Illuminate\Support\Carbon::parse($run->started_at)->timestamp);
                    if (!$new) {
                        throw new BackupOperationException('Command completed but no new archive was found.');
                    }
                    $this->query()->where('id', $id)->update(['archive' => $new['name']]);
                    $message = 'New archive confirmed in Spaces.';
                } else {
                    $message = 'Spatie cleanup completed.';
                }
            } else {
                throw new BackupOperationException('Invalid backup operation.');
            }
            $this->query()->where('id', $id)->where('status', 'running')->update([
                'status' => 'successful', 'message' => $message,
                'finished_at' => now(), 'updated_at' => now(),
            ]);
            return true;
        } catch (Throwable $e) {
            report($e);
            // Exception bodies may contain paths, credentials or SQL. Do not
            // expose arbitrary third-party exception messages in the dashboard.
            $this->fail($id, $e instanceof BackupOperationException
                ? $e->getMessage()
                : 'Operation unsuccessful ('.class_basename($e).'). See Laravel logs for details.');
            return false;
        } finally {
            try {
                $this->archives->forget();
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    public function fail(int $id, string $message): void
    {
        $this->query()->where('id', $id)->whereIn('status', ['queued', 'running'])->update([
            'status' => 'failed', 'message' => $message,
            'finished_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function monitor(): void
    {
        $this->archives->requireProduction();
        try {
            $this->archives->purgeVerificationFiles();
        } catch (Throwable $e) {
            report($e);
        }
        // An abandoned queued request must not execute later. Worker timeouts
        // are normally handled by failed(); this also catches killed processes.
        $this->query()->where(function ($q) {
            $q->where('status', 'queued')->where('created_at', '<', now()->subMinutes(30));
        })->orWhere(function ($q) {
            $q->where('status', 'running')->where(function ($q) {
                $q->where('trigger', 'manual')->where('started_at', '<', now()->subMinutes(15))
                    ->orWhere(fn ($q) => $q->where('trigger', 'scheduled')->where('started_at', '<', now()->subHours(6)));
            });
        })->update([
            'status' => 'failed', 'message' => 'Operation did not finish within its monitoring window.',
            'finished_at' => now(), 'updated_at' => now(),
        ]);

        // Only report a missing nightly run after 01:15. Check the actual
        // archive date as well, so the day this module is first deployed does
        // not report a backup that was already created by the old scheduler.
        if (now()->format('H:i') >= '01:15') {
            $key = 'backup:'.now()->toDateString();
            if (!$this->query()->where('schedule_key', $key)->exists()) {
                try {
                    $rows = $this->archives->listing(true)['rows'];
                    $hasToday = collect($rows)->contains(fn ($row) =>
                        str_starts_with($row['name'], now()->format('Y-m-d').'-')
                    );
                    if (!$hasToday) {
                        $this->query()->insertOrIgnore([
                            'action' => 'backup', 'trigger' => 'scheduled', 'status' => 'missed',
                            'schedule_key' => $key, 'message' => 'No nightly run or dated archive found.',
                            'created_at' => now(), 'updated_at' => now(), 'finished_at' => now(),
                        ]);
                    }
                } catch (Throwable $e) {
                    report($e); // Native backup:monitor independently alerts on unreachable storage.
                }
            }
        }

        // Native Spatie alerts cover its own failures; these audit alerts also
        // cover misses, queue failures, lock conflicts and interrupted jobs.
        foreach ($this->query()->whereIn('status', ['failed', 'missed'])
            ->whereNull('notified_at')->orderBy('id')->limit(20)->get() as $run) {
            try {
                Mail::raw("SafeWorksite backup operation #{$run->id}\n"
                    ."Action: {$run->action}\nStatus: {$run->status}\n"
                    ."{$run->message}\nSee Website Admin > System Backups.",
                    fn ($mail) => $mail->to('support@openhands.com.au')
                        ->subject('SafeWorksite backup alert: '.$run->status));
                $this->query()->where('id', $run->id)->update(['notified_at' => now()]);
            } catch (Throwable $e) {
                Log::warning('System backup alert could not be sent', ['run_id' => $run->id]);
                report($e);
            }
        }
    }
}
