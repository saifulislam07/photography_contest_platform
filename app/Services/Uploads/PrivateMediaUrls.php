<?php

namespace App\Services\Uploads;

use App\Enums\UploadStatus;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Short-lived signed URLs for private derivatives, issued only after an access check.
 *
 * - owner: thumb and preview of their own uploads
 * - staff with entries.view: everything
 * - judges: forAssignedJudge(), after JudgeAccess checked the assignment (blind contract)
 */
class PrivateMediaUrls
{
    public function canView(?User $viewer, Upload $upload, string $kind): bool
    {
        if ($viewer === null || $upload->status !== UploadStatus::Ready || ! in_array($kind, ['thumb', 'preview'], true)) {
            return false;
        }

        return $upload->isOwnedBy($viewer) || $viewer->can('entries.view');
    }

    public function url(?User $viewer, Upload $upload, string $kind): ?string
    {
        if (! $this->canView($viewer, $upload, $kind)) {
            return null;
        }

        return $this->sign($upload, $kind);
    }

    /**
     * For a judge's own assignment in an open round (checked by
     * App\Services\Judging\JudgeAccess): thumb or preview only.
     */
    public function forAssignedJudge(Upload $upload, string $kind): ?string
    {
        if ($upload->status !== UploadStatus::Ready || ! in_array($kind, ['thumb', 'preview'], true)) {
            return null;
        }

        return $this->sign($upload, $kind);
    }

    private function sign(Upload $upload, string $kind): string
    {
        return Storage::disk(UploadFiles::diskFor($kind))->temporaryUrl(
            UploadFiles::derivativeKeys($upload->id)[$kind],
            now()->addMinutes((int) config('uploads.signed_url_ttl_minutes')),
        );
    }
}
