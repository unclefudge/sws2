<?php

$config = require base_path('vendor/spatie/laravel-backup/config/backup.php');

/*
|--------------------------------------------------------------------------
| SafeWorksite Backup Configuration
|--------------------------------------------------------------------------
*/

// Backup name
$config['backup']['name'] = config('app.name');

// Files to include
$config['backup']['source']['files']['include'] = [
    base_path('app'),
    base_path('bootstrap'),
    base_path('config'),
    base_path('database'),
    base_path('routes'),
    base_path('resources'),
    base_path('composer.json'),
    base_path('composer.lock'),
];

// Files to exclude
$config['backup']['source']['files']['exclude'] = [
    base_path('vendor'),
    base_path('node_modules'),

    // FileBank is stored in DigitalOcean Spaces
    public_path('filebank'),

    // Laravel caches
    storage_path('framework/cache'),
    storage_path('framework/sessions'),
    storage_path('framework/views'),
];

$config['backup']['source']['files']['follow_links'] = false;
$config['backup']['source']['files']['ignore_unreadable_directories'] = false;
$config['backup']['source']['files']['relative_path'] = null;

// Database backup
$config['backup']['source']['databases'] = ['mysql'];
$config['backup']['database_dump_compressor'] = null;

// Backup destination
$config['backup']['destination']['filename_prefix'] = '';
$config['backup']['destination']['disks'] = ['backup_spaces'];

// Notifications
$config['notifications']['notifications'] = [
    \Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification::class => ['mail'],
    \Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification::class => ['mail'],
    \Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification::class => ['mail'],
    \Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification::class => [],
    \Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification::class => [],
    \Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification::class => [],
];

$config['notifications']['mail']['to'] = 'support@openhands.com.au';

// Backup monitoring
$config['monitor_backups'] = [
    [
        'name' => config('app.name'),
        'disks' => ['backup_spaces'],
        'health_checks' => [
            \Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays::class => 1,
            \Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes::class => 5000,
        ],
    ],
];

// Backup retention
$config['cleanup']['default_strategy'] = [
    'keep_all_backups_for_days' => 7,
    'keep_daily_backups_for_days' => 10,
    'keep_weekly_backups_for_weeks' => 5,
    'keep_monthly_backups_for_months' => 12,
    'keep_yearly_backups_for_years' => 3,
    'delete_oldest_backups_when_using_more_megabytes_than' => 150000,
];

return $config;