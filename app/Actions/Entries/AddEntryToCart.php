<?php

namespace App\Actions\Entries;

use App\Data\EntryData;
use App\Enums\EntryStatus;
use App\Models\Entry;
use App\Models\User;
use App\Services\Entries\CartService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moves a complete draft into the user's open cart (status in_cart).
 */
class AddEntryToCart
{
    public function __construct(
        private readonly EntryRules $rules,
        private readonly CartService $carts,
    ) {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(User $user, Entry $entry): Entry
    {
        abort_unless($entry->isOwnedBy($user), 404);

        if ($entry->status === EntryStatus::InCart) {
            return $entry;
        }

        if ($entry->status !== EntryStatus::Draft) {
            throw ValidationException::withMessages(['entry' => __('Only draft entries can be added to the cart.')]);
        }

        return DB::transaction(function () use ($user, $entry) {
            // Lock the user's row so two tabs cannot both use the last free slot.
            User::query()->whereKey($user->id)->lockForUpdate()->first();

            $entry->load('category', 'images');
            $this->rules->handle($user, $entry->category, EntryData::fromEntry($entry), $entry, complete: true);

            $cart = $this->carts->openOrCreate($user, $entry->edition_id);
            $cart->items()->firstOrCreate(['entry_id' => $entry->id]);

            $entry->forceFill(['status' => EntryStatus::InCart])->save();

            return $entry;
        });
    }
}
