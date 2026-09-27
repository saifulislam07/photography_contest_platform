<?php

namespace App\Services\Entries;

use App\Data\CartSummary;
use App\Enums\CartStatus;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use RuntimeException;

/**
 * Finds or opens the one open cart per user and edition, and summarises it.
 */
class CartService
{
    public function open(User $user, int $editionId): ?Cart
    {
        return Cart::query()
            ->where('user_id', $user->id)
            ->where('edition_id', $editionId)
            ->where('status', CartStatus::Open)
            ->first();
    }

    /**
     * Two tabs may race to open a cart; the unique index lets only one win.
     */
    public function openOrCreate(User $user, int $editionId): Cart
    {
        if ($cart = $this->open($user, $editionId)) {
            return $cart;
        }

        try {
            $cart = new Cart;
            $cart->forceFill(['user_id' => $user->id, 'edition_id' => $editionId])->save();

            return $cart;
        } catch (UniqueConstraintViolationException) {
            return $this->open($user, $editionId) ?? throw new RuntimeException('Could not open a cart.');
        }
    }

    public function summary(?Cart $cart): CartSummary
    {
        if ($cart === null) {
            return CartSummary::empty();
        }

        $items = $cart->items()->with('entry.category', 'entry.images')->get()
            ->filter(fn (CartItem $item) => $item->entry !== null)
            ->values();

        return CartSummary::fromItems($cart, $items);
    }
}
