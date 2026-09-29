<?php

namespace App\Actions\Moderation;

use App\Enums\ModerationAction;
use App\Enums\RoundStatus;
use App\Mail\TemplateMail;
use App\Models\Award;
use App\Models\Certificate;
use App\Models\Entry;
use App\Models\EntryResult;
use App\Models\JudgingRound;
use App\Models\RoundAssignment;
use App\Models\RoundEntry;
use App\Models\UploadDuplicate;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Reject, disqualify, restore or withdraw one entry. Checks the permission and
 * the current status, records who did it and why (activity log "moderation"),
 * closes the entry's open duplicate flags and emails the entrant.
 */
class ModerateEntry
{
    /**
     * @throws AuthorizationException when the actor lacks the permission
     * @throws ValidationException when the entry is not in a status the action accepts
     */
    public function handle(Entry $entry, ModerationAction $action, User $actor, string $reason): Entry
    {
        if (! $actor->can($action->permission())) {
            throw new AuthorizationException("You may not {$action->value} entries.");
        }

        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Give a reason — it is sent to the entrant.']);
        }

        DB::transaction(function () use ($entry, $action, $actor, $reason) {
            /** @var Entry $locked */
            $locked = Entry::query()->lockForUpdate()->findOrFail($entry->id);
            $from = $locked->status;

            if (! in_array($from, $action->allowedFrom(), true)) {
                throw ValidationException::withMessages([
                    'action' => "Entry {$locked->code} is {$from->value}; it cannot be {$action->pastTense()}.",
                ]);
            }

            $locked->forceFill([
                'status' => $action->targetStatus(),
                'rejection_reason' => $action === ModerationAction::Restore ? null : mb_substr($reason, 0, 500),
                'withdrawn_at' => $action === ModerationAction::Withdraw ? now() : ($action === ModerationAction::Restore ? null : $locked->withdrawn_at),
                'moderated_at' => now(),
                'moderated_by' => $actor->id,
            ])->save();

            if ($action !== ModerationAction::Restore) {
                // Out of judging: the entry leaves every round that is not finalized
                // (finalized rounds keep their record).
                $rounds = JudgingRound::query()->where('edition_id', $locked->edition_id)
                    ->whereIn('status', [RoundStatus::Draft, RoundStatus::Open, RoundStatus::Closed])->pluck('id');
                RoundEntry::query()->whereIn('round_id', $rounds)->where('entry_id', $locked->id)->delete();
                RoundAssignment::query()->whereIn('round_id', $rounds)->where('entry_id', $locked->id)->delete();

                $uploadIds = $locked->images()->pluck('upload_id');

                UploadDuplicate::query()
                    ->whereNull('reviewed_at')
                    ->where(fn ($query) => $query->whereIn('upload_id', $uploadIds)->orWhereIn('matched_upload_id', $uploadIds))
                    ->update(['reviewed_at' => now(), 'review_outcome' => 'actioned', 'reviewed_by' => $actor->id]);

                // Results (Phase 18): unpublished awards and results go; issued certificates are revoked.
                if (! $locked->edition()->value('results_published_at')) {
                    Award::query()->where('entry_id', $locked->id)->delete();
                    EntryResult::query()->where('entry_id', $locked->id)->delete();
                }
                Certificate::query()->where('entry_id', $locked->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
            } else {
                Certificate::query()->where('entry_id', $locked->id)->update(['revoked_at' => null]);
            }

            activity('moderation')
                ->performedOn($locked)
                ->causedBy($actor)
                ->event($action->value)
                ->withProperties(['from' => $from->value, 'to' => $action->targetStatus()->value, 'reason' => $reason])
                ->log("Entry {$locked->code} {$action->pastTense()}");

            $entry->setRawAttributes($locked->getAttributes(), true);
        });

        $entry->loadMissing(['user', 'category']);

        Mail::to($entry->user)->queue(new TemplateMail($action->templateKey(), [
            'name' => $entry->user->name,
            'entry_code' => $entry->code,
            'entry_title' => $entry->title ?: __('Untitled'),
            'category' => $entry->category->name,
            'reason' => $reason,
            'entries_url' => route('account.entries.index'),
        ]));

        return $entry;
    }
}
