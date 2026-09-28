<?php

namespace App\Actions\Privacy;

use App\Mail\TemplateMail;
use App\Models\Edition;
use App\Models\GuardianConsent;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * An entrant under 18 names a parent or guardian; the guardian gets a link to
 * confirm. Asking again (other address, or a lost email) replaces the pending
 * request; a confirmed consent for the same guardian is kept.
 */
class RequestGuardianConsent
{
    /** Minimum minutes between two emails for the same entrant and edition. */
    private const RESEND_AFTER_MINUTES = 5;

    /**
     * @throws ValidationException
     */
    public function handle(User $user, Edition $edition, string $name, string $email, ?string $ip): GuardianConsent
    {
        $email = Str::lower(trim($email));

        if ($email === Str::lower($user->email)) {
            throw ValidationException::withMessages(['guardian_email' => __("Enter your parent's or guardian's email address, not your own.")]);
        }

        $consent = GuardianConsent::query()->firstOrNew(['user_id' => $user->id, 'edition_id' => $edition->id]);

        if ($consent->exists && $consent->isConfirmed() && $consent->guardian_email === $email) {
            return $consent;
        }

        if ($consent->exists && $consent->guardian_email === $email && $consent->requested_at->greaterThan(now()->subMinutes(self::RESEND_AFTER_MINUTES))) {
            throw ValidationException::withMessages(['guardian_email' => __('We just sent the email. Please wait a few minutes before sending it again.')]);
        }

        $token = $consent->issueToken();
        $consent->fill([
            'guardian_name' => trim($name),
            'guardian_email' => $email,
            'requested_ip' => $ip,
            'requested_at' => now(),
        ])->save();

        Mail::to($email, $consent->guardian_name)->queue(new TemplateMail('guardian.consent_request', [
            'guardian_name' => $consent->guardian_name,
            'entrant_name' => $user->name,
            'edition_name' => $edition->name,
            'confirm_url' => route('guardian-consent.show', $token),
            'rules_url' => route('legal.show', 'rules'),
        ]));

        return $consent;
    }
}
