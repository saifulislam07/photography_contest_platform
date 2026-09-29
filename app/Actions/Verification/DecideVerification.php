<?php

namespace App\Actions\Verification;

use App\Actions\Moderation\ModerateEntry;
use App\Enums\EntryStatus;
use App\Enums\ModerationAction;
use App\Enums\VerificationStatus;
use App\Mail\TemplateMail;
use App\Models\User;
use App\Models\VerificationRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * An admin's verdict on a verification request. Verified: the entrant is told
 * the entry is confirmed. Failed: the entry is disqualified with the reason
 * (ModerateEntry emails the entrant and removes it from open rounds).
 */
class DecideVerification
{
    public function __construct(private readonly ModerateEntry $moderate)
    {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(VerificationRequest $request, bool $verified, string $reason, User $actor): VerificationRequest
    {
        if (! $request->status->isOpen()) {
            throw ValidationException::withMessages(['decision' => __('This request was already decided.')]);
        }

        if (! $verified && trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('Give the reason — it is sent to the entrant.')]);
        }

        DB::transaction(function () use ($request, $verified, $reason, $actor) {
            $request->update([
                'status' => $verified ? VerificationStatus::Verified : VerificationStatus::Failed,
                'admin_notes' => filled($reason) ? trim($reason) : null,
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);

            $entry = $request->entry;

            if (! $verified && $entry->status === EntryStatus::Submitted) {
                $this->moderate->handle($entry, ModerationAction::Disqualify, $actor, $reason);
            }
        });

        if ($verified) {
            $request->loadMissing('entry.user');

            Mail::to($request->entry->user)->queue(new TemplateMail('verification.accepted', [
                'name' => $request->entry->user->name,
                'entry_code' => $request->entry->code,
                'entry_title' => $request->entry->title ?: __('Untitled'),
            ]));
        }

        return $request;
    }
}
