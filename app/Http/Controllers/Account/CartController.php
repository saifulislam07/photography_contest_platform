<?php

namespace App\Http\Controllers\Account;

use App\Actions\Entries\AddEntryToCart;
use App\Actions\Entries\RemoveEntryFromCart;
use App\Http\Controllers\Controller;
use App\Models\Entry;
use App\Models\User;
use App\Services\Entries\CartService;
use App\Services\Entries\EntryPresenter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The cart: entries waiting for payment. Prices arrive in Phase 10, checkout in 11.
 */
class CartController extends Controller
{
    public function show(Request $request, CartService $carts, EntryPresenter $presenter): Response
    {
        $user = $this->user($request);
        $edition = current_edition();
        $cart = $edition ? $carts->open($user, $edition->id) : null;

        $entries = Entry::query()
            ->whereIn('id', $carts->summary($cart)->entryIds)
            ->with('category', 'images.upload')
            ->orderBy('category_id')
            ->get();

        seo()->title(__('Cart'))->noindex();

        return Inertia::render('User/Cart', [
            'entries' => $presenter->list($user, $entries),
            'summary' => $carts->summary($cart)->toArray(),
            // CHECKOUT SLOT: Phase 10 adds the price breakdown, Phase 11 enables checkout.
            'checkoutEnabled' => false,
        ]);
    }

    public function store(Request $request, Entry $entry, AddEntryToCart $add): RedirectResponse
    {
        $add->handle($this->user($request), $entry);

        return back()->with('status', 'entry-added-to-cart');
    }

    public function destroy(Request $request, Entry $entry, RemoveEntryFromCart $remove): RedirectResponse
    {
        $remove->handle($this->user($request), $entry);

        return back()->with('status', 'entry-removed-from-cart');
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
