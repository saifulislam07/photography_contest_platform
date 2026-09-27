<?php

namespace App\Actions\Uploads;

use App\Enums\UploadStatus;
use App\Jobs\ProcessUpload;
use App\Models\Upload;
use App\Services\Uploads\MultipartStorage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Finishes the multipart upload, verifies the stored object really exists with
 * the declared size, then queues processing. Idempotent for already-completed uploads.
 */
class CompleteUpload
{
    public function __construct(private readonly MultipartStorage $storage)
    {
        //
    }

    /**
     * @param  list<array{PartNumber: int, ETag: string}>  $parts
     *
     * @throws ValidationException
     */
    public function handle(Upload $upload, array $parts): Upload
    {
        if ($upload->status !== UploadStatus::Pending) {
            return $upload; // retried request after success
        }

        try {
            $this->storage->complete($upload->path, (string) $upload->s3_upload_id, $parts);
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['file' => __('The upload could not be completed. Please try again.')]);
        }

        $size = $this->storage->size($upload->path);

        if ($size === null) {
            throw ValidationException::withMessages(['file' => __('The uploaded file could not be found. Please upload it again.')]);
        }

        if ($size !== $upload->declared_size) {
            $this->storage->delete($upload->path);
            $upload->forceFill([
                'status' => UploadStatus::Rejected,
                'rejection_reason' => __('The file arrived incomplete or changed during upload. Please upload it again.'),
                's3_upload_id' => null,
            ])->save();

            return $upload;
        }

        $upload->forceFill(['status' => UploadStatus::Uploaded, 's3_upload_id' => null])->save();

        ProcessUpload::dispatch($upload);

        return $upload;
    }
}
