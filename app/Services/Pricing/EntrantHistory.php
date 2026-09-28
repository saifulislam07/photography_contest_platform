<?php

namespace App\Services\Pricing;

use App\Enums\EntryStatus;
use App\Enums\OrderStatus;
use App\Models\Entry;
use App\Models\Order;
use App\Models\User;

/**
 * Whether someone has paid for entries before (coupon audiences): a paid order
 * in another edition, or (for data from before orders existed) a submitted entry.
 */
class EntrantHistory
{
    public function paidInAnotherEdition(User $user, int $editionId): bool
    {
        $paidOrder = Order::query()
            ->where('user_id', $user->id)
            ->where('edition_id', '!=', $editionId)
            ->whereIn('status', [OrderStatus::Paid, OrderStatus::PartiallyRefunded])
            ->exists();

        return $paidOrder || Entry::query()
            ->where('user_id', $user->id)
            ->where('edition_id', '!=', $editionId)
            ->status([EntryStatus::Submitted, EntryStatus::Withdrawn, EntryStatus::Rejected, EntryStatus::Disqualified])
            ->exists();
    }
}
