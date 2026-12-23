<?php

namespace Tests\Feature;

use App\Services\Backups\BackupArchives;
use App\Services\Backups\BackupOperationException;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
use ZipArchive;

class SystemBackupSafetyTest extends TestCase
{
    private function productionConfig(): BackupArchives
    {
        // No database connection or real Spaces calls are made.
        $this->app->instance('env', 'prod');
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.database' => 'sws_prod',
            'backup.backup.destination.disks' => ['backup_spaces'],
            'backup.backup.name' => 'SafeWorksite',
            'filesystems.disks.backup_spaces.root' => 'backups',
            'filesystems.disks.backup_spaces.visibility' => 'private',
        ]);

        return app(BackupArchives::class);
    }

    public function test_non_production_cannot_access_backup_storage(): void
    {
        $archives = $this->productionConfig();
        $this->app->instance('env', 'dev');
        $this->assertFalse($archives->enabled());
        $this->expectException(BackupOperationException::class);
        $archives->disk();
    }

    public function test_production_environment_with_dev_database_is_disabled(): void
    {
        $archives = $this->productionConfig();
        config(['database.connections.mysql.database' => 'sws_dev']);
        $this->assertFalse($archives->enabled());
    }

    public function test_guest_cannot_access_backup_module(): void
    {
        try {
            app(BackupArchives::class)->authorise();
            $this->fail('Guest should be denied.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_archive_name_cannot_escape_backup_prefix(): void
    {
        $archives = $this->productionConfig();
        $this->assertTrue($archives->validName('2026-12-23-00-02-02.zip'));
        $this->assertFalse($archives->validName('../2026-12-23-00-02-02.zip'));
        $this->assertFalse($archives->validName('2026-12-23-00-02-02.zip/secret'));
        $this->assertSame('SafeWorksite/2026-12-23-00-02-02.zip',
            $archives->path('2026-12-23-00-02-02.zip'));
        $this->expectException(HttpException::class);
        $archives->path('../secret.zip');
    }

    public function test_verify_accepts_synthetic_archive_with_production_dump(): void
    {
        $archives = $this->productionConfig();
        Storage::fake('backup_spaces');
        $this->putSyntheticZip('db-dumps/mysql-sws_prod.sql');
        $archives->verify('2026-12-23-00-02-02.zip');
        $this->assertTrue(true);
    }

    public function test_verify_rejects_archive_without_production_dump(): void
    {
        $archives = $this->productionConfig();
        Storage::fake('backup_spaces');
        $this->putSyntheticZip('db-dumps/mysql-sws_dev.sql');
        $this->expectException(BackupOperationException::class);
        $archives->verify('2026-12-23-00-02-02.zip');
    }

    private function putSyntheticZip(string $entry): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'sws-test-');
        $zip = new ZipArchive();
        try {
            $this->assertTrue($zip->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE));
            $zip->addFromString($entry, '-- synthetic test dump');
            $zip->close();
            Storage::disk('backup_spaces')->put('SafeWorksite/2026-12-23-00-02-02.zip', file_get_contents($temp));
        } finally {
            unlink($temp);
        }
    }
}
