<?php

namespace App\Services\Operations;

use App\Console\Commands\BackupRestoreTest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Spatie\Backup\BackupDestination\BackupDestination;
use Throwable;

/**
 * Newest backup on the backup disk and the last restore rehearsal, for Admin → Operations.
 * Listing a bucket is slow, so the answer is cached for a few minutes.
 */
class BackupStatus
{
    /**
     * @return array{disk: string, newest: ?array{path: string, date: string, megabytes: float}, count: int, error: ?string, restoreTest: ?array<string, mixed>}
     */
    public function summary(): array
    {
        $disk = (string) (((array) config('backup.backup.destination.disks'))[0] ?? 'local');

        /** @var array{newest: ?array{path: string, date: string, megabytes: float}, count: int, error: ?string} $listing */
        $listing = Cache::remember('operations:backup-status', 300, function () use ($disk) {
            if (config("filesystems.disks.{$disk}.driver") === 's3' && blank(config("filesystems.disks.{$disk}.bucket"))) {
                return ['newest' => null, 'count' => 0, 'error' => "The backup disk \"{$disk}\" has no bucket: set R2_BACKUP_BUCKET (or BACKUP_DISK=local to try it out)."];
            }

            try {
                $backups = BackupDestination::create($disk, (string) config('backup.backup.name'))->backups();
                $newest = $backups->first();

                return [
                    'newest' => $newest ? [
                        'path' => $newest->path(),
                        'date' => $newest->date()->toIso8601ZuluString(),
                        'megabytes' => round($newest->sizeInBytes() / 1048576, 1),
                    ] : null,
                    'count' => $backups->count(),
                    'error' => null,
                ];
            } catch (Throwable $e) {
                return ['newest' => null, 'count' => 0, 'error' => 'Backup disk unreachable: '.Str::limit($e->getMessage(), 200)];
            }
        });

        /** @var array<string, mixed>|null $restoreTest */
        $restoreTest = Cache::get(BackupRestoreTest::RESULT_CACHE_KEY);

        return ['disk' => $disk, ...$listing, 'restoreTest' => $restoreTest];
    }
}
