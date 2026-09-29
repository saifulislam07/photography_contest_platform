<?php

namespace App\Actions\Appeals;

use App\Enums\EntryStatus;
use App\Models\Appeal;
use App\Models\Entry;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * An entrant contests a disqualification: once per entry, within
 * config('contest.appeal_days') days of the decision.
 */
class SubmitAppeal
{
    /**
     * @throws ValidationException
     */
    public function handle(User $user, Entry $entry, string $reason): Appeal
    {
        abort_unless($entry->isOwnedBy($user), 404);

        if ($entry->status !== EntryStatus::Disqualified) {
            throw ValidationException::withMessages(['reason' => __('Only a disqualification can be appealed.')]);
        }

        if (Appeal::query()->where('entry_id', $entry->id)->exists()) {
            throw ValidationException::withMessages(['reason' => __('You have already appealed this decision. An entry can be appealed only once.')]);
        }

        $days = (int) config('contest.appeal_days', 14);

        if ($entry->moderated_at === null || $entry->moderated_at->lt(now()->subDays($days))) {
            throw ValidationException::withMessages(['reason' => __('Appeals must be made within :days days of the decision.', ['days' => $days])]);
        }

        $appeal = Appeal::query()->create(['entry_id' => $entry->id, 'user_id' => $user->id, 'reason' => trim($reason)]);

        activity('appeals')->causedBy($user)->performedOn($entry)->event('appeal_submitted')->log("Appeal submitted for entry {$entry->code}");

        return $appeal;
    }
}
