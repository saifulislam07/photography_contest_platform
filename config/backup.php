<?php

use Spatie\Backup\Notifications\Notifiable;
use Spatie\Backup\Notifications\Notifications\BackupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\BackupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\CleanupHasFailedNotification;
use Spatie\Backup\Notifications\Notifications\CleanupWasSuccessfulNotification;
use Spatie\Backup\Notifications\Notifications\HealthyBackupWasFoundNotification;
use Spatie\Backup\Notifications\Notifications\UnhealthyBackupWasFoundNotification;
use Spatie\Backup\Tasks\Cleanup\Strategies\DefaultStrategy;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumAgeInDays;
use Spatie\Backup\Tasks\Monitor\HealthChecks\MaximumStorageInMegabytes;

/*
| Daily database backups (Phase 20) to their own R2 bucket, kept 30 days.
|
| Photos are not in these archives: originals and derivatives live in R2, which is
| durable on its own. The schedule is in routes/console.php; restoring is described in
| docs/runbook.md and rehearsed with `php artisan backup:restore-test`.
*/

$alertChannels = env('OPS_SLACK_WEBHOOK_URL') ? ['mail', 'slack'] : ['mail'];

return [

    'backup' => [
        // Folder name inside the backup disk; keep it stable or the monitor loses track.
        'name' => env('BACKUP_NAME', 'photo-contest'),

        'source' => [
            'files' => [
                // Database-only backups (`backup:run --only-db`); nothing on the app server is unique.
                'include' => [],
                'exclude' => [],
                'follow_links' => false,
                'ignore_unreadable_directories' => false,
                'relative_path' => null,
            ],

            'databases' => [
                env('DB_CONNECTION', 'mysql'),
            ],
        ],

        'database_dump_compressor' => null,
        'database_dump_file_timestamp_format' => null,
        'database_dump_filename_base' => 'database',
        'database_dump_file_extension' => '',

        'destination' => [
            'compression_method' => ZipArchive::CM_DEFAULT,
            'compression_level' => 9,
            'filename_prefix' => '',
            // s3_backups = the R2_BACKUP_BUCKET (config/filesystems.php); `local` for trying it out.
            'disks' => [env('BACKUP_DISK', 's3_backups')],
            'continue_on_failure' => false,
        ],

        'temporary_directory' => storage_path('app/backup-temp'),

        // The archive holds personal data: encrypt it (AES-256) in production.
        'password' => env('BACKUP_ARCHIVE_PASSWORD'),
        'encryption' => 'default',

        'verify_backup' => true,
        'tries' => 2,
        'retry_delay' => 60,
    ],

    // Only problems are announced; successes would be daily noise.
    'notifications' => [
        'notifications' => [
            BackupHasFailedNotification::class => $alertChannels,
            UnhealthyBackupWasFoundNotification::class => $alertChannels,
            CleanupHasFailedNotification::class => $alertChannels,
            BackupWasSuccessfulNotification::class => [],
            HealthyBackupWasFoundNotification::class => [],
            CleanupWasSuccessfulNotification::class => [],
        ],

        'notifiable' => Notifiable::class,

        'mail' => [
            // `?:` not a default: an empty OPS_ALERT_EMAIL= in .env must fall back too (spatie rejects "").
            'to' => env('OPS_ALERT_EMAIL') ?: env('MAIL_FROM_ADDRESS') ?: 'hello@example.com',
            'from' => [
                'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
                'name' => env('MAIL_FROM_NAME', 'Example'),
            ],
        ],

        'slack' => [
            'webhook_url' => env('OPS_SLACK_WEBHOOK_URL', ''),
            'channel' => null,
            'username' => null,
            'icon' => null,
        ],

        'discord' => [
            'webhook_url' => '',
            'username' => '',
            'avatar_url' => '',
        ],

        'webhook' => [
            'url' => '',
        ],
    ],

    'log_channel' => null,

    // `backup:monitor` (daily): unhealthy when the newest backup is older than a day.
    'monitor_backups' => [
        [
            'name' => env('BACKUP_NAME', 'photo-contest'),
            'disks' => [env('BACKUP_DISK', 's3_backups')],
            'health_checks' => [
                MaximumAgeInDays::class => 1,
                MaximumStorageInMegabytes::class => (int) env('BACKUP_MAX_STORAGE_MB', 50000),
            ],
        ],
    ],

    // 30-day retention: every daily backup is kept for 30 days, then deleted.
    'cleanup' => [
        'strategy' => DefaultStrategy::class,

        'default_strategy' => [
            'keep_all_backups_for_days' => 30,
            'keep_daily_backups_for_days' => 0,
            'keep_weekly_backups_for_weeks' => 0,
            'keep_monthly_backups_for_months' => 0,
            'keep_yearly_backups_for_years' => 0,
            'delete_oldest_backups_when_using_more_megabytes_than' => (int) env('BACKUP_MAX_STORAGE_MB', 50000),
        ],

        'tries' => 1,
        'retry_delay' => 0,
    ],

];
