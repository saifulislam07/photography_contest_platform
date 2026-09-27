<?php

use App\Actions\Editions\ActivateEdition;
use App\Enums\CouponType;
use App\Enums\EditionPhase;
use App\Enums\EntryStatus;
use App\Enums\PricingModel;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\FeeTier;
use App\Models\User;
use App\Services\Entries\CartService;
use App\Services\Pricing\CouponUsage;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('s3_private');
    Storage::disk('s3_private')->buildTemporaryUrlsUsing(fn (string $path) => "https://signed.test/{$path}");

    // Early bird now, regular in 10 days.
    $this->edition = Edition::factory()->withWindows([
        'early_bird' => now()->subDay()->toDateTimeString(),
        'regular' => now()->addDays(10)->toDateTimeString(),
        'closed' => now()->addDays(40)->toDateTimeString(),
    ])->create();
    app(ActivateEdition::class)->handle($this->edition);
    $this->edition->forceFill(['current_phase' => EditionPhase::EarlyBird])->save();

    FeeTier::factory()->for($this->edition)->phase(EditionPhase::EarlyBird)
        ->model(PricingModel::PerEntry, ['USD' => ['first_entry' => 2000], 'BDT' => ['first_entry' => 100000]])->create();
    FeeTier::factory()->for($this->edition)->phase(EditionPhase::Regular)
        ->model(PricingModel::PerEntry, ['USD' => ['first_entry' => 2500], 'BDT' => ['first_entry' => 150000]])->create();

    $this->category = Category::factory()->for($this->edition)->create();
    $this->user = User::factory()->create(['country' => 'US']);

    // Two entries in the cart.
    $cart = app(CartService::class)->openOrCreate($this->user, $this->edition->id);
    foreach (range(1, 2) as $i) {
        $entry = Entry::factory()->for($this->user)->for($this->category)->status(EntryStatus::InCart)->create();
        $cart->items()->create(['entry_id' => $entry->id]);
    }
    $this->cart = $cart;
});

it('shows the live breakdown with the current tier and the coming price rise', function () {
    $this->actingAs($this->user)->get(route('account.cart'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('User/Cart')
            ->where('price.total.formatted', 'USD 40')
            ->where('price.phase', 'early_bird')
            ->where('price.nextPriceChange.subtotal.formatted', 'USD 50')
            ->where('price.payable', true)
            ->where('currency.current', 'USD')
            ->where('currency.canSwitch', false)
            ->where('checkoutEnabled', false));
});

it('applies a valid coupon and keeps it on the cart', function () {
    Coupon::factory()->for($this->edition)->create(['code' => 'HALF', 'type' => CouponType::Percent, 'value' => 50]);

    $this->actingAs($this->user)->post(route('account.cart.coupon'), ['code' => 'half'])->assertSessionHasNoErrors();

    expect($this->cart->fresh()->coupon_code)->toBe('HALF');
    $this->get(route('account.cart'))->assertInertia(fn (Assert $page) => $page->where('price.total.formatted', 'USD 20')->where('price.coupon.code', 'HALF'));

    $this->delete(route('account.cart.coupon.remove'));
    expect($this->cart->fresh()->coupon_code)->toBeNull();
});

it('explains why a coupon is refused and does not keep it', function () {
    Coupon::factory()->for($this->edition)->create(['code' => 'LATER', 'combinable_with_early_bird' => false]);

    $this->actingAs($this->user)->post(route('account.cart.coupon'), ['code' => 'LATER'])
        ->assertSessionHasErrors(['code' => 'This code can’t be combined with early-bird prices. It will work once regular prices start.']);
    $this->post(route('account.cart.coupon'), ['code' => 'NOPE'])->assertSessionHasErrors('code');

    expect($this->cart->fresh()->coupon_code)->toBeNull();
});

it('shows a saved coupon that stopped being valid without applying it', function () {
    $coupon = Coupon::factory()->for($this->edition)->create(['code' => 'ONCE', 'max_uses' => 1]);
    $this->actingAs($this->user)->post(route('account.cart.coupon'), ['code' => 'ONCE']);

    // Someone else's checkout holds the only use now.
    $otherCart = app(CartService::class)->openOrCreate(User::factory()->create(), $this->edition->id);
    app(CouponUsage::class)->reserve($coupon, $otherCart, now()->addHour());

    $this->get(route('account.cart'))->assertInertia(fn (Assert $page) => $page
        ->where('price.coupon', null)
        ->where('price.couponRejection.reason', 'used_up')
        ->where('price.total.formatted', 'USD 40'));
});

it('charges BDT for Bangladesh and lets entrants switch only when allowed', function () {
    $this->user->update(['country' => 'BD']);

    $this->actingAs($this->user)->get(route('account.cart'))->assertInertia(fn (Assert $page) => $page->where('price.total.formatted', 'BDT 2,000'));
    $this->put(route('account.cart.currency'), ['currency' => 'USD'])->assertForbidden();

    $this->edition->update(['settings' => ['allow_currency_switch' => true]]);
    $this->put(route('account.cart.currency'), ['currency' => 'USD'])->assertRedirect();
    $this->put(route('account.cart.currency'), ['currency' => 'EUR'])->assertSessionHasErrors('currency');

    $this->get(route('account.cart'))->assertInertia(fn (Assert $page) => $page->where('price.total.formatted', 'USD 40')->where('currency.canSwitch', true));
});

it('holds coupon uses with reservations that expire and can be released', function () {
    $coupon = Coupon::factory()->for($this->edition)->create(['max_uses' => 1]);
    $usage = app(CouponUsage::class);

    $usage->reserve($coupon, $this->cart, now()->addMinutes(60));
    $usage->reserve($coupon, $this->cart, now()->addMinutes(90)); // renewing does not double-count

    expect($usage->used($coupon, now()))->toBe(1)
        ->and($usage->used($coupon, now(), $this->cart->id))->toBe(0)
        ->and($usage->used($coupon, now()->addMinutes(91)))->toBe(0);

    $usage->release($this->cart);
    expect($usage->used($coupon, now()))->toBe(0);
});

it('fills the public fees table from the fee tiers', function () {
    FeeTier::factory()->for($this->edition)->phase(EditionPhase::Regular)->create([
        'category_id' => $this->category->id,
        'pricing_model' => PricingModel::PerCategoryFirstPlusAdditional,
        'prices' => ['USD' => ['first_entry' => 3000, 'additional_entry' => 1500]],
    ]);

    $this->get(route('fees'))->assertInertia(fn (Assert $page) => $page
        ->component('Public/Fees')
        ->has('fees', 2)
        ->where('fees.0.phase', 'early_bird')
        ->where('fees.0.tiers.0.prices.USD', 'USD 20 per entry')
        ->where('fees.0.tiers.0.prices.BDT', 'BDT 1,000 per entry')
        ->where('fees.1.tiers.1.category', $this->category->name)
        ->where('fees.1.tiers.1.prices.USD', 'USD 30 for the first entry in a category, USD 15 for each additional one'));
});

it('shows the fees placeholder without tiers', function () {
    FeeTier::query()->delete();

    $this->get(route('fees'))->assertInertia(fn (Assert $page) => $page->where('fees', null));
});

it('does not price an empty cart', function () {
    Cart::query()->delete();

    $this->actingAs($this->user)->get(route('account.cart'))->assertInertia(fn (Assert $page) => $page->where('price', null));
});
