<?php

namespace App\Http\Controllers\Account;

use App\Actions\Entries\AddEntryToCart;
use App\Actions\Entries\RemoveEntryFromCart;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\GuardianConsent;
use App\Models\Order;
use App\Models\User;
use App\Services\Entries\AgePolicy;
use App\Services\Entries\CartService;
use App\Services\Entries\EntryPresenter;
use App\Services\Payments\GatewayManager;
use App\Services\Pricing\CartPricing;
use App\Services\Pricing\CurrencyResolver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The cart: entries waiting for payment, with the live price breakdown.
 * Checkout arrives in Phase 11.
 */
class CartController extends Controller
{
    public function __construct(
        private readonly CartService $carts,
        private readonly CartPricing $pricing,
        private readonly CurrencyResolver $currencies,
    ) {
        //
    }

    public function show(Request $request, EntryPresenter $presenter, GatewayManager $gateways): Response
    {
        $user = $this->user($request);
        $edition = $this->edition();
        $cart = $edition ? $this->carts->open($user, $edition->id) : null;
        $summary = $this->carts->summary($cart);

        $entries = Entry::query()
            ->whereIn('id', $summary->entryIds)
            ->with('category', 'images.upload')
            ->orderBy('category_id')
            ->get();

        seo()->title(__('Cart'))->noindex();

        $currency = $edition ? $this->currencies->for($user, $edition, $cart) : null;
        $pending = $cart ? Order::query()->where('cart_id', $cart->id)->where('status', OrderStatus::Pending)->latest('id')->first() : null;

        return Inertia::render('User/Cart', [
            'entries' => $presenter->list($user, $entries),
            'summary' => $summary->toArray(),
            'price' => $edition && ! $summary->isEmpty() ? $this->pricing->price($user, $edition, $cart)->toArray() : null,
            'currency' => $edition ? [
                'current' => $this->currencies->for($user, $edition, $cart),
                'canSwitch' => $this->currencies->canSwitch($edition),
                'options' => $this->currencies->available(),
            ] : null,
            'timezone' => $edition?->timezone,
            'gateways' => $currency ? $gateways->availableFor($currency) : [],
            // A method was paused by staff (gateway outage): "try again soon" instead of "not available".
            'paymentsPaused' => $currency !== null && $gateways->pausedFor($currency),
            // An unfinished payment holds the entries until it expires.
            'pendingOrder' => $pending ? [
                'number' => $pending->number,
                'total' => $pending->totalMoney()->format(),
                'expiresAt' => $pending->expires_at?->toIso8601ZuluString(),
            ] : null,
            'checkoutEnabled' => $edition?->acceptsSubmissionsAt(now()) ?? false,
            // Under 18: a parent or guardian must confirm before checkout.
            'guardian' => $edition ? $this->guardian($user, $edition) : null,
            // Personal referral codes still to use (Phase 24), offered next to the coupon field.
            'personalCoupons' => $edition ? Coupon::query()->where('user_id', $user->id)->where('edition_id', $edition->id)->where('is_active', true)
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))->whereDoesntHave('redemptions')
                ->get(['code', 'value'])->map(fn (Coupon $c) => ['code' => $c->code, 'percent' => $c->value])->values() : [],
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

    /**
     * Apply a coupon: kept on the cart only if it is valid right now.
     */
    public function applyCoupon(Request $request): RedirectResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:40']]);
        [$user, $edition, $cart] = $this->openCart($request);

        $price = $this->pricing->price($user, $edition, $cart, $data['code']);

        if ($price->couponRejection !== null) {
            throw ValidationException::withMessages(['code' => $price->couponRejection['message']]);
        }

        $cart->update(['coupon_code' => $price->coupon['code'] ?? null]);

        return back()->with('status', 'coupon-applied');
    }

    public function removeCoupon(Request $request): RedirectResponse
    {
        [, , $cart] = $this->openCart($request);
        $cart->update(['coupon_code' => null]);

        return back()->with('status', 'coupon-removed');
    }

    public function currency(Request $request): RedirectResponse
    {
        [$user, $edition, $cart] = $this->openCart($request);
        abort_unless($this->currencies->canSwitch($edition), 403);

        $data = $request->validate(['currency' => ['required', Rule::in($this->currencies->available())]]);
        $cart->update(['currency' => $data['currency']]);

        return back();
    }

    /**
     * @return array{0: User, 1: Edition, 2: Cart}
     */
    private function openCart(Request $request): array
    {
        $user = $this->user($request);
        $edition = $this->edition();
        $cart = $edition ? $this->carts->open($user, $edition->id) : null;

        abort_if($edition === null || $cart === null, 404);

        return [$user, $edition, $cart];
    }

    private function edition(): ?Edition
    {
        $current = current_edition();

        return $current ? Edition::query()->with('phaseWindows')->find($current->id) : null;
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    /**
     * @return array{required: bool, consent: array{name: string, email: string, requestedAt: string, confirmed: bool}|null}|null
     */
    private function guardian(User $user, Edition $edition): ?array
    {
        if (! app(AgePolicy::class)->isMinor($user, $edition)) {
            return null;
        }

        $consent = GuardianConsent::query()->where('user_id', $user->id)->where('edition_id', $edition->id)->first();

        return [
            'required' => true,
            'consent' => $consent ? [
                'name' => $consent->guardian_name,
                'email' => $consent->guardian_email,
                'requestedAt' => $consent->requested_at->toIso8601ZuluString(),
                'confirmed' => $consent->isConfirmed(),
            ] : null,
        ];
    }
}
