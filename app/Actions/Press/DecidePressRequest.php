<?php

namespace App\Actions\Press;

use App\Enums\PressRequestStatus;
use App\Mail\TemplateMail;
use App\Models\PressRequest;
use App\Models\User;
use App\Services\Gallery\PressAccess;
use App\Settings\GallerySettings;
use Illuminate\Support\Facades\Mail;
use InvalidArgumentException;

/**
 * Staff decide a press request (Phase 21): approve (access for GallerySettings days, emailed
 * link), decline (emailed, with the note) or revoke an approval (no email).
 */
class DecidePressRequest
{
    public function __construct(
        private readonly PressAccess $access,
        private readonly GallerySettings $settings,
    ) {
        //
    }

    public function handle(PressRequest $press, PressRequestStatus $decision, User $staff, ?string $note = null): PressRequest
    {
        $allowed = match ($decision) {
            PressRequestStatus::Approved => [PressRequestStatus::Pending, PressRequestStatus::Rejected, PressRequestStatus::Revoked, PressRequestStatus::Approved],
            PressRequestStatus::Rejected => [PressRequestStatus::Pending],
            PressRequestStatus::Revoked => [PressRequestStatus::Approved],
            PressRequestStatus::Pending => [],
        };

        if (! in_array($press->status, $allowed, true)) {
            throw new InvalidArgumentException("A {$press->status->value} press request cannot be {$decision->value}.");
        }

        $press->forceFill([
            'status' => $decision,
            'decided_by' => $staff->id,
            'decided_at' => now(),
            'decision_note' => $note,
            'access_expires_at' => match ($decision) {
                PressRequestStatus::Approved => now()->addDays(max(1, $this->settings->press_access_days)),
                default => null,
            },
        ])->save();

        if ($decision === PressRequestStatus::Approved) {
            Mail::to($press->email)->queue(new TemplateMail('press.access_granted', [
                'name' => $press->name,
                'outlet' => $press->outlet,
                'access_url' => $this->access->accessUrl($press),
                'expires_on' => $press->access_expires_at?->toFormattedDayDateString() ?? '',
            ]));
        }

        if ($decision === PressRequestStatus::Rejected) {
            Mail::to($press->email)->queue(new TemplateMail('press.request_declined', [
                'name' => $press->name,
                'outlet' => $press->outlet,
                'note' => $note ?: __('We can only give access to accredited media.'),
            ]));
        }

        return $press;
    }
}
