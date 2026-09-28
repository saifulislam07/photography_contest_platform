<?php

namespace App\Services\Notifications;

use App\Enums\EntryStatus;
use App\Models\Edition;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

/**
 * Who gets deadline and price reminders for an edition: verified users with
 * reminders switched on who either have unfinished entries in it (draft, in the
 * cart, awaiting payment) or entered an earlier edition but not this one yet.
 */
class ReminderAudience
{
    /** Entries that still need the entrant to act. */
    public const UNFINISHED = [EntryStatus::Draft, EntryStatus::InCart, EntryStatus::PendingPayment];

    /**
     * Each user has `unfinished_count` loaded.
     *
     * @return LazyCollection<int, User>
     */
    public function for(Edition $edition): LazyCollection
    {
        $unfinished = fn (Builder $query) => $query->where('edition_id', $edition->id)->whereIn('status', self::UNFINISHED);

        return User::query()
            ->whereNotNull('email_verified_at')
            ->where(fn (Builder $query) => $query
                ->whereHas('entries', $unfinished)
                ->orWhere(fn (Builder $query) => $query
                    ->whereHas('entries', fn (Builder $entries) => $entries->where('edition_id', '!=', $edition->id)->whereNotNull('submitted_at'))
                    ->whereDoesntHave('entries', fn (Builder $entries) => $entries->where('edition_id', $edition->id)->whereNotNull('submitted_at'))))
            ->withCount(['entries as unfinished_count' => $unfinished])
            ->lazyById(500)
            ->filter(fn (User $user) => $user->wantsNotification('reminders'));
    }
}
