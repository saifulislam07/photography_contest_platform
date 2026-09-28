<?php

namespace App\Actions\Privacy;

use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use App\Mail\TemplateMail;
use App\Models\PrivacyRequest;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Schedule (or cancel) the deletion of an account. It runs after a
 * PrivacyRequest::GRACE_DAYS grace period (`privacy:process`), during which the
 * user can cancel from their settings.
 */
class ScheduleAccountDeletion
{
    public function handle(User $user, bool $cancel = false): ?PrivacyRequest
    {
        $open = PrivacyRequest::query()->where('user_id', $user->id)->openDeletion()->first();

        if ($cancel) {
            $open?->forceFill(['status' => PrivacyRequestStatus::Cancelled, 'completed_at' => now()])->save();

            return $open;
        }

        if ($open !== null) {
            return $open;
        }

        $request = PrivacyRequest::query()->create([
            'user_id' => $user->id,
            'type' => PrivacyRequestType::Deletion,
            'status' => PrivacyRequestStatus::Scheduled,
            'scheduled_for' => now()->addDays(PrivacyRequest::GRACE_DAYS),
        ]);

        Mail::to($user)->queue(new TemplateMail('privacy.deletion_scheduled', [
            'name' => $user->name,
            'deletion_date' => $request->scheduled_for?->toFormattedDateString(),
            'settings_url' => route('account.settings'),
        ]));

        return $request;
    }
}
