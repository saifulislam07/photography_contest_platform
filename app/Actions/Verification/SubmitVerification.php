<?php

namespace App\Actions\Verification;

use App\Enums\UploadStatus;
use App\Enums\VerificationStatus;
use App\Models\VerificationRequest;
use Illuminate\Validation\ValidationException;

/**
 * The entrant hands in the files uploaded for a verification request (plus
 * notes). They can add files and hand in again until the due date.
 */
class SubmitVerification
{
    /**
     * @throws ValidationException
     */
    public function handle(VerificationRequest $request, ?string $notes): VerificationRequest
    {
        if (! $request->acceptsFiles()) {
            throw ValidationException::withMessages(['files' => __('This request is closed.')]);
        }

        if (! $request->uploads()->where('status', UploadStatus::Ready)->exists()) {
            throw ValidationException::withMessages(['files' => __('Upload at least one file first (wait until it shows as received).')]);
        }

        $request->update([
            'status' => VerificationStatus::Submitted,
            'user_notes' => filled($notes) ? trim((string) $notes) : null,
            'submitted_at' => now(),
        ]);

        return $request;
    }
}
