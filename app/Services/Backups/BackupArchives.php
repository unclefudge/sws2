<?php

namespace App\Services\Backups;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class BackupArchives
{
    public function enabled(): bool
    {
        return app()->environment('prod')
            && config('database.default') === 'mysql'
            && config('database.connections.mysql.database') === 'sws_prod'
            && config('backup.backup.destination.disks') === ['backup_spaces']
            && config('filesystems.disks.backup_spaces.root') === 'backups'
            && config('filesystems.disks.backup_spaces.visibility') === 'private';
    }

    public function authorise(): void
    {
        abort_unless(auth()->check() && auth()->user()->hasRole2('web-admin'), 403);
    }

    public function requireProduction(): void
    {
        if (!$this->enabled()) {
            throw new BackupOperationException('Production backup access is disabled for this environment.');
        }
    }

    private function prefix(): string
    {
        $name = config('backup.backup.name');
        if (!is_string($name) || !preg_match('/\A[A-Za-z0-9 _.-]+\z/', $name) || in_array($name, ['.', '..'], true)) {
            throw new BackupOperationException('Invalid backup name.');
        }
        return $name;
    }

    public function validName(string $name): bool
    {
        return strlen($name) <= 180
            && preg_match('/\A\d{4}-\d{2}-\d{2}-\d{2}-\d{2}-\d{2}(?:-[A-Za-z0-9_-]+)?\.zip\z/', $name) === 1;
    }

    public function path(string $name): string
    {
        $this->requireProduction();
        abort_unless($this->validName($name), 404);

        return $this->prefix().'/'.$name;
    }

    public function disk()
    {
        $this->requireProduction();

        return Storage::disk('backup_spaces');
    }

    public function forget(): void
    {
        Cache::forget('system-backups:archives:v1');
    }

    public function listing(bool $fresh = false): array
    {
        $this->requireProduction();
        if ($fresh) {
            $this->forget();
        }

        return Cache::remember('system-backups:archives:v1', 60, function () {
            $disk = $this->disk();
            $rows = [];
            $prefix = $this->prefix();
            foreach ($disk->getDriver()->listContents($prefix, false) as $entry) {
                if (!$entry->isFile() || !str_ends_with($entry->path(), '.zip')) {
                    continue;
                }
                $name = basename($entry->path());
                $rows[] = [
                    'name' => $name,
                    'bytes' => $entry->fileSize() ?? $disk->size($entry->path()),
                    'modified' => $entry->lastModified() ?? $disk->lastModified($entry->path()),
                    'supported' => $this->validName($name),
                ];
            }
            usort($rows, fn ($a, $b) => $b['modified'] <=> $a['modified']);

            return ['rows' => $rows, 'checked_at' => now()->timestamp];
        });
    }

    public function health(array $listing): array
    {
        $rows = $listing['rows'];
        $bytes = array_sum(array_column($rows, 'bytes'));
        $latest = $rows[0] ?? null;
        $checks = config('backup.monitor_backups.0.health_checks', []);
        $maxAge = (int) ($checks[\Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays::class] ?? 1);
        $maxBytes = (int) ($checks[\Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes::class] ?? 5000) * 1024 * 1024;
        $fresh = $latest && $latest['modified'] >= now()->subDays($maxAge)->timestamp
            && $latest['modified'] <= now()->addMinutes(5)->timestamp;

        return [
            'latest' => $latest, 'bytes' => $bytes, 'count' => count($rows),
            'healthy' => $fresh && $bytes <= $maxBytes,
            'max_bytes' => $maxBytes, 'max_age' => $maxAge,
        ];
    }

    private function verificationDirectory(): string
    {
        $directory = storage_path('app/system-backup-checks');
        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new BackupOperationException('Unable to create private verification directory.');
        }
        if (is_link($directory) || !chmod($directory, 0700)) {
            throw new BackupOperationException('Unable to secure verification directory.');
        }
        return $directory;
    }

    public function purgeVerificationFiles(): void
    {
        $this->requireProduction();
        foreach (glob($this->verificationDirectory().'/sws-backup-check-*') ?: [] as $file) {
            if (!is_link($file) && is_file($file) && filemtime($file) < now()->subDay()->timestamp) {
                unlink($file);
            }
        }
    }

    // Stream to a private temporary file; verify every entry's CRC and length.
    // No archive contents are extracted or executed.
    public function verify(string $name): void
    {
        $path = $this->path($name);
        $disk = $this->disk();
        $bytes = $disk->size($path);
        if ($bytes > 1024 * 1024 * 1024 || $bytes <= 0) {
            throw new BackupOperationException('Archive exceeds the 1 GiB verification limit or is empty.');
        }
        $temp = tempnam($this->verificationDirectory(), 'sws-backup-check-');
        if ($temp === false) {
            throw new BackupOperationException('Could not allocate verification file.');
        }
        $source = $target = null;
        $zip = new ZipArchive();
        $opened = false;
        try {
            $source = $disk->readStream($path);
            $target = fopen($temp, 'wb');
            if (!is_resource($source) || !is_resource($target)
                || stream_copy_to_stream($source, $target, $bytes + 1) !== $bytes) {
                throw new BackupOperationException('Archive download was incomplete.');
            }
            fclose($target);
            $target = null;
            if ($zip->open($temp, ZipArchive::CHECKCONS | ZipArchive::RDONLY) !== true) {
                throw new BackupOperationException('ZIP structure is invalid or unreadable.');
            }
            $opened = true;
            $hasDatabase = false;
            $total = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false) {
                    throw new BackupOperationException('ZIP entry metadata is unreadable.');
                }
                if (str_ends_with($stat['name'], '/')) {
                    continue;
                }
                $total += $stat['size'];
                if ($total > 5 * 1024 * 1024 * 1024) {
                    throw new BackupOperationException('Archive exceeds the 5 GiB expanded verification limit.');
                }
                $stream = $zip->getStreamIndex($i);
                if ($stream === false) {
                    throw new BackupOperationException('ZIP entry is unreadable (possibly encrypted).');
                }
                try {
                    $hash = hash_init('crc32b');
                    $read = hash_update_stream($hash, $stream);
                    if ($read !== $stat['size'] || hash_final($hash) !== sprintf('%08x', $stat['crc'])) {
                        throw new BackupOperationException('ZIP entry size or CRC does not match.');
                    }
                } finally {
                    fclose($stream);
                }
                if ($stat['name'] === 'db-dumps/mysql-sws_prod.sql' && $stat['size'] > 0) {
                    $hasDatabase = true;
                }
            }
            if (!$hasDatabase) {
                throw new BackupOperationException('Expected production SQL dump not found.');
            }
        } finally {
            if ($opened) {
                $zip->close();
            }
            if (is_resource($source)) {
                fclose($source);
            }
            if (is_resource($target)) {
                fclose($target);
            }
            unlink($temp);
        }
    }
}
