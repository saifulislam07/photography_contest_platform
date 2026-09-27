<?php

namespace App\Actions\Entries;

use App\Enums\EntryStatus;
use App\Models\CartItem;
use App\Models\Entry;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Takes an entry out of the open cart and makes it a draft again.
 */
class RemoveEntryFromCart
{
    public function handle(User $user, Entry $entry): Entry
    {
        abort_unless($entry->isOwnedBy($user), 404);

        if ($entry->status !== EntryStatus::InCart) {
            return $entry;
        }

        return DB::transaction(function () use ($entry) {
            CartItem::query()
                ->where('entry_id', $entry->id)
                ->whereHas('cart', fn ($query) => $query->where('status', 'open'))
                ->delete();

            $entry->forceFill(['status' => EntryStatus::Draft])->save();

            return $entry;
        });
    }
}
