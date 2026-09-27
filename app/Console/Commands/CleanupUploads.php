<?php

namespace App\Console\Commands;

use App\Enums\UploadStatus;
use App\Models\Upload;
use App\Services\Uploads\MultipartStorage;
use App\Services\Uploads\UploadFiles;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('uploads:cleanup')]
#[Description('Abort stale multipart uploads and delete unattached or rejected uploads (scheduled hourly)')]
class CleanupUploads extends Command
{
    public function handle(MultipartStorage $storage, UploadFiles $files): int
    {
        $aborted = 0;
        $deleted = 0;

        // 1. Never completed: abort the multipart upload so storage frees the parts.
        Upload::query()
            ->where('status', UploadStatus::Pending)
            ->where('created_at', '<', now()->subHours((int) config('uploads.pending_ttl_hours')))
            ->each(function (Upload $upload) use ($storage, &$aborted) {
                try {
                    if ($upload->s3_upload_id) {
                        $storage->abort($upload->path, $upload->s3_upload_id);
                    }
                    $upload->delete();
                    $aborted++;
                } catch (Throwable $e) {
                    report($e);
                }
            });

        // 2. Processed but never used in an entry, or rejected/failed: remove the original too.
        $stale = Upload::query()->unattached()->where(fn ($query) => $query
            ->where(fn ($q) => $q->where('status', UploadStatus::Ready)
                ->where('created_at', '<', now()->subDays((int) config('uploads.unattached_ttl_days'))))
            ->orWhere(fn ($q) => $q->whereIn('status', [UploadStatus::Rejected, UploadStatus::Failed])
                ->where('created_at', '<', now()->subDays((int) config('uploads.rejected_ttl_days')))));

        $stale->each(function (Upload $upload) use ($storage, $files, &$deleted) {
            try {
                $files->deleteAll($upload, $storage); // original + thumb/preview/public
                $upload->delete();
                $deleted++;
            } catch (Throwable $e) {
                report($e);
            }
        });

        $this->info("Aborted {$aborted} stale uploads, deleted {$deleted} unused uploads.");

        return self::SUCCESS;
    }
}
