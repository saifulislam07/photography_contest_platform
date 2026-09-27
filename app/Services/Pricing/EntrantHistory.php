<?php

namespace App\Services\Pricing;

use App\Enums\EntryStatus;
use App\Models\Entry;
use App\Models\User;

/**
 * Whether someone has paid for entries before (coupon audiences).
 * ORDERS SLOT: until Phase 11 an entry counts as paid once it is submitted.
 */
class EntrantHistory
{
    public function paidInAnotherEdition(User $user, int $editionId): bool
    {
        return Entry::query()
            ->where('user_id', $user->id)
            ->where('edition_id', '!=', $editionId)
            ->status([EntryStatus::Submitted, EntryStatus::Withdrawn, EntryStatus::Rejected, EntryStatus::Disqualified])
            ->exists();
    }
}
