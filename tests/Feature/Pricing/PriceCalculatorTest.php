<?php

use App\Data\CartSummary;
use App\Enums\CouponAudience;
use App\Enums\CouponRejection;
use App\Enums\CouponType;
use App\Enums\EditionPhase;
use App\Enums\EntryStatus;
use App\Enums\PricingModel;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\CouponReservation;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\FeeTier;
use App\Models\User;
use App\Services\Pricing\PriceCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
 * Timeline used throughout (UTC):
 *   early bird 2030-01-01 → regular 2030-02-01 → late 2030-03-01 → closed 2030-04-01
 */
const EB = '2030-01-15 12:00:00';
const REG = '2030-02-15 12:00:00';
const LATE = '2030-03-15 12:00:00';

beforeEach(function () {
    $this->edition = Edition::factory()->withWindows([
        'early_bird' => '2030-01-01 00:00:00',
        'regular' => '2030-02-01 00:00:00',
        'late' => '2030-03-01 00:00:00',
        'closed' => '2030-04-01 00:00:00',
    ])->create();

    $this->street = Category::factory()->for($this->edition)->create(['name' => ['en' => 'Street']]);
    $this->nature = Category::factory()->for($this->edition)->create(['name' => ['en' => 'Nature']]);

    // Default: per entry USD 20 / 25 / 30 and BDT 1,000 / 1,500 / 2,000 by period.
    foreach ([[EditionPhase::EarlyBird, 2000, 100000], [EditionPhase::Regular, 2500, 150000], [EditionPhase::Late, 3000, 200000]] as [$phase, $usd, $bdt]) {
        FeeTier::factory()->for($this->edition)->phase($phase)
            ->model(PricingModel::PerEntry, ['USD' => ['first_entry' => $usd], 'BDT' => ['first_entry' => $bdt]])
            ->create();
    }

    $this->user = User::factory()->create(['country' => 'US']);
    $this->calc = app(PriceCalculator::class);
});

/**
 * @param  array<int, int>  $counts  category id => entries
 */
function summaryOf(Edition $edition, array $counts, ?int $cartId = null): CartSummary
{
    $categories = [];
    $ids = [];
    foreach ($counts as $categoryId => $count) {
        $category = Category::query()->findOrFail($categoryId);
        $categories[] = ['categoryId' => $categoryId, 'category' => $category->name, 'type' => $category->type->value, 'count' => $count];
        $ids = [...$ids, ...range(count($ids) + 1, count($ids) + $count)];
    }

    return new CartSummary($cartId, $edition->id, $ids, $categories);
}

function priceAt(string $at, array $counts, ?string $coupon = null, ?string $currency = null, ?User $user = null, ?int $cartId = null)
{
    $test = test();

    return $test->calc->calculate($test->edition, summaryOf($test->edition, $counts, $cartId), $user ?? $test->user, CarbonImmutable::parse($at, 'UTC'), $coupon, $currency);
}

function coupon(array $attributes = []): Coupon
{
    return Coupon::factory()->for(test()->edition)->create(['code' => 'SAVE', ...$attributes]);
}

// --- Pricing models -----------------------------------------------------------

it('prices per entry', function () {
    $price = priceAt(REG, [test()->street->id => 3, test()->nature->id => 1]);

    expect($price->subtotal->amount)->toBe(4 * 2500)
        ->and($price->total->amount)->toBe(10000)
        ->and($price->lines)->toHaveCount(2)
        ->and($price->lines[0]->description)->toBe('3 × USD 25')
        ->and($price->phase)->toBe(EditionPhase::Regular)
        ->and($price->isPayable())->toBeTrue();
});

it('prices first plus additional entries per category', function () {
    FeeTier::query()->where('phase', EditionPhase::Regular)->update([
        'pricing_model' => PricingModel::PerCategoryFirstPlusAdditional,
        'prices' => json_encode(['USD' => ['first_entry' => 3000, 'additional_entry' => 1500]]),
    ]);

    $price = priceAt(REG, [test()->street->id => 3, test()->nature->id => 1]);

    // Street: 30 + 15 + 15; Nature: 30.
    expect($price->lines[0]->amount->amount)->toBe(6000)
        ->and($price->lines[0]->unitPrices)->toBe([3000, 1500, 1500])
        ->and($price->lines[1]->amount->amount)->toBe(3000)
        ->and($price->total->amount)->toBe(9000);
});

it('prices bundles with the rest at the single-entry price', function (int $count, int $expected) {
    FeeTier::query()->where('phase', EditionPhase::Regular)->update([
        'pricing_model' => PricingModel::Bundle,
        'prices' => json_encode(['USD' => ['first_entry' => 2500, 'bundle_size' => 5, 'bundle_price' => 10001]]),
    ]);

    $line = priceAt(REG, [test()->street->id => $count])->lines[0];

    expect($line->amount->amount)->toBe($expected)
        ->and(array_sum($line->unitPrices))->toBe($expected)
        ->and($line->unitPrices)->toHaveCount($count);
})->with([
    'under one bundle' => [3, 7500],
    'exactly one bundle' => [5, 10001],
    'bundle + 2' => [7, 10001 + 5000],
    'two bundles' => [10, 20002],
]);

it('uses a category tier before the default tier', function () {
    FeeTier::factory()->for(test()->edition)->phase(EditionPhase::Regular)->create([
        'category_id' => test()->nature->id,
        'prices' => ['USD' => ['first_entry' => 900]],
    ]);

    $price = priceAt(REG, [test()->street->id => 1, test()->nature->id => 2]);

    expect($price->lines[0]->amount->amount)->toBe(2500)
        ->and($price->lines[1]->amount->amount)->toBe(1800);
});

// --- Price periods ------------------------------------------------------------

it('switches tiers exactly at the phase boundary', function (string $at, EditionPhase $phase, int $unit) {
    $price = priceAt($at, [test()->street->id => 1]);

    expect($price->phase)->toBe($phase)->and($price->total->amount)->toBe($unit);
})->with([
    'first second of early bird' => ['2030-01-01 00:00:00', EditionPhase::EarlyBird, 2000],
    'last second of early bird' => ['2030-01-31 23:59:59', EditionPhase::EarlyBird, 2000],
    'first second of regular' => ['2030-02-01 00:00:00', EditionPhase::Regular, 2500],
    'last second of regular' => ['2030-02-28 23:59:59', EditionPhase::Regular, 2500],
    'first second of late' => ['2030-03-01 00:00:00', EditionPhase::Late, 3000],
]);

it('refuses to price outside the entry periods', function (string $at) {
    $price = priceAt($at, [test()->street->id => 1]);

    expect($price->isPayable())->toBeFalse()
        ->and($price->lines)->toBe([])
        ->and($price->warnings)->toContain('Entries are not being accepted right now.');
})->with(['before opening' => ['2029-12-31 23:59:59'], 'closed' => ['2030-04-01 00:00:00']]);

it('uses a forced phase over the dates', function () {
    test()->edition->forceFill(['forced_phase' => EditionPhase::Late])->save();

    expect(priceAt(EB, [test()->street->id => 1])->total->amount)->toBe(3000);
});

it('warns and is not payable when a category has no price in the currency', function () {
    FeeTier::query()->where('phase', EditionPhase::Regular)->update(['prices' => json_encode(['USD' => ['first_entry' => 2500]])]);

    $price = priceAt(REG, [test()->street->id => 1], currency: 'BDT');

    expect($price->isPayable())->toBeFalse()
        ->and($price->warnings[0])->toContain('No entry fee is set for Street in BDT');
});

it('announces when prices rise, and not when they stay the same', function () {
    $early = priceAt(EB, [test()->street->id => 2]);

    expect($early->nextPriceChange['phase'])->toBe(EditionPhase::Regular)
        ->and($early->nextPriceChange['at']->toDateTimeString())->toBe('2030-02-01 00:00:00')
        ->and($early->nextPriceChange['subtotal']->amount)->toBe(5000);

    FeeTier::query()->where('phase', EditionPhase::Late)->update(['prices' => json_encode(['USD' => ['first_entry' => 2500], 'BDT' => ['first_entry' => 150000]])]);

    expect(priceAt(REG, [test()->street->id => 2])->nextPriceChange)->toBeNull();
});

// --- Currencies ---------------------------------------------------------------

it('charges BDT for Bangladesh and USD for everyone else', function () {
    $bd = User::factory()->create(['country' => 'BD']);

    expect(priceAt(REG, [test()->street->id => 2], user: $bd)->total->format())->toBe('BDT 3,000')
        ->and(priceAt(REG, [test()->street->id => 2])->total->format())->toBe('USD 50')
        ->and(priceAt(REG, [test()->street->id => 2], currency: 'BDT')->currency)->toBe('BDT');
});

// --- Coupons: discounts -------------------------------------------------------

it('takes a percentage off with half-up rounding', function () {
    FeeTier::query()->where('phase', EditionPhase::Regular)->update(['prices' => json_encode(['USD' => ['first_entry' => 3333]])]);
    coupon(['type' => CouponType::Percent, 'value' => 15]);

    $price = priceAt(REG, [test()->street->id => 1], 'save');

    expect($price->discountTotal()->amount)->toBe(500) // 499.95 → 500
        ->and($price->total->amount)->toBe(2833)
        ->and($price->coupon['code'])->toBe('SAVE')
        ->and($price->discounts[0]->label)->toBe('Code SAVE (15% off)');
});

it('limits percentage and fixed discounts to eligible categories', function () {
    coupon(['type' => CouponType::Percent, 'value' => 50, 'category_ids' => [test()->nature->id]]);

    $price = priceAt(REG, [test()->street->id => 2, test()->nature->id => 2], 'SAVE');

    expect($price->discountTotal()->amount)->toBe(2500)->and($price->total->amount)->toBe(7500);
});

it('takes a fixed amount off, never below zero', function () {
    coupon(['type' => CouponType::Fixed, 'value' => 1000, 'currency' => 'USD']);
    expect(priceAt(REG, [test()->street->id => 1], 'SAVE')->total->amount)->toBe(1500);

    Coupon::query()->update(['value' => 99900]);
    $price = priceAt(REG, [test()->street->id => 1], 'SAVE');

    expect($price->total->amount)->toBe(0)
        ->and($price->discountTotal()->amount)->toBe(2500)
        ->and($price->isFree())->toBeTrue();
});

it('waives the most expensive entries for free-entry coupons', function () {
    FeeTier::factory()->for(test()->edition)->phase(EditionPhase::Regular)->create([
        'category_id' => test()->nature->id,
        'prices' => ['USD' => ['first_entry' => 4000]],
    ]);
    coupon(['type' => CouponType::FreeEntries, 'value' => 2]);

    $price = priceAt(REG, [test()->street->id => 2, test()->nature->id => 1], 'SAVE');

    // 40 (nature) + 25 (street) are waived; one 25 remains.
    expect($price->discountTotal()->amount)->toBe(6500)->and($price->total->amount)->toBe(2500);
});

it('turns a full fee waiver into a zero total', function () {
    coupon(['type' => CouponType::FreeEntries, 'value' => 10]);

    $price = priceAt(REG, [test()->street->id => 3], 'SAVE');

    expect($price->total->amount)->toBe(0)->and($price->isFree())->toBeTrue()->and($price->isPayable())->toBeTrue();
});

it('allows 100% coupons', function () {
    coupon(['type' => CouponType::Percent, 'value' => 100]);

    expect(priceAt(REG, [test()->street->id => 3], 'SAVE')->total->amount)->toBe(0);
});

it('matches codes case-insensitively and ignores surrounding spaces', function () {
    coupon(['code' => 'spring25']);

    expect(Coupon::sole()->code)->toBe('SPRING25')
        ->and(priceAt(REG, [test()->street->id => 1], '  Spring25 ')->coupon)->not->toBeNull();
});

// --- Coupons: rejections ------------------------------------------------------

function rejection(string $at = REG, array $counts = [], ?User $user = null, ?string $currency = null, ?int $cartId = null): ?CouponRejection
{
    $price = priceAt($at, $counts ?: [test()->street->id => 1], 'SAVE', $currency, $user, $cartId);

    // A rejected coupon never changes the price.
    if ($price->couponRejection !== null) {
        expect($price->discounts)->toBe([])->and($price->total->equals($price->subtotal))->toBeTrue();
    }

    return $price->couponRejection['reason'] ?? null;
}

it('rejects unknown codes and codes of other editions', function () {
    expect(rejection())->toBe(CouponRejection::NotFound);

    Coupon::factory()->create(['code' => 'SAVE']); // another edition
    expect(rejection())->toBe(CouponRejection::NotFound);
});

it('treats a personal coupon as unknown for anyone but its owner (Phase 24)', function () {
    $owner = User::factory()->create(['country' => 'US']);
    coupon()->forceFill(['user_id' => $owner->id])->save();

    expect(rejection())->toBe(CouponRejection::NotFound)
        ->and(rejection(user: $owner))->toBeNull();
});

it('rejects inactive coupons', function () {
    coupon(['is_active' => false]);

    expect(rejection())->toBe(CouponRejection::Inactive);
});

it('respects the start (inclusive) and end (exclusive) moments', function () {
    coupon(['starts_at' => '2030-02-15 12:00:00', 'ends_at' => '2030-02-20 00:00:00']);

    expect(rejection('2030-02-15 11:59:59'))->toBe(CouponRejection::NotStarted)
        ->and(rejection('2030-02-15 12:00:00'))->toBeNull()
        ->and(rejection('2030-02-19 23:59:59'))->toBeNull()
        ->and(rejection('2030-02-20 00:00:00'))->toBe(CouponRejection::Expired);
});

it('counts paid redemptions and live reservations towards max uses', function () {
    $coupon = coupon(['max_uses' => 2]);
    $other = User::factory()->create();

    CouponRedemption::create(['coupon_id' => $coupon->id, 'user_id' => $other->id, 'amount' => 100, 'currency' => 'USD']);
    expect(rejection())->toBeNull();

    $cart = new Cart;
    $cart->forceFill(['user_id' => $other->id, 'edition_id' => test()->edition->id])->save();
    CouponReservation::create(['coupon_id' => $coupon->id, 'user_id' => $other->id, 'cart_id' => $cart->id, 'expires_at' => '2030-02-15 13:00:00']);

    expect(rejection())->toBe(CouponRejection::UsedUp)
        // An expired reservation no longer counts…
        ->and(rejection('2030-02-15 13:00:00'))->toBeNull()
        // …and a cart's own reservation never blocks it.
        ->and(rejection(cartId: $cart->id))->toBeNull();
});

it('limits uses per user', function () {
    $coupon = coupon(['max_uses_per_user' => 1]);
    CouponRedemption::create(['coupon_id' => $coupon->id, 'user_id' => test()->user->id, 'amount' => 100, 'currency' => 'USD']);

    expect(rejection())->toBe(CouponRejection::UsedByUser)
        ->and(rejection(user: User::factory()->create(['country' => 'US'])))->toBeNull();
});

it('requires a minimum number of entries', function () {
    coupon(['min_entries' => 3]);

    expect(rejection(counts: [test()->street->id => 2]))->toBe(CouponRejection::MinEntries)
        ->and(rejection(counts: [test()->street->id => 2, test()->nature->id => 1]))->toBeNull();

    $price = priceAt(REG, [test()->street->id => 1], 'SAVE');
    expect($price->couponRejection['message'])->toBe('This code needs at least 3 entries in your cart.');
});

it('rejects carts without eligible categories', function () {
    coupon(['category_ids' => [test()->nature->id]]);

    expect(rejection())->toBe(CouponRejection::Categories)
        ->and(priceAt(REG, [test()->street->id => 1], 'SAVE')->couponRejection['message'])->toBe('This code is only valid for: Nature.');
});

it('limits coupons to countries', function () {
    coupon(['country_codes' => ['BD', 'IN']]);

    expect(rejection())->toBe(CouponRejection::Country)
        ->and(rejection(user: User::factory()->create(['country' => 'IN'])))->toBeNull();
});

it('checks first-time and returning audiences', function () {
    $returning = User::factory()->create(['country' => 'US']);
    $previous = Category::factory()->create();
    Entry::factory()->for($returning)->for($previous)->status(EntryStatus::Submitted)->create();

    coupon(['audience' => CouponAudience::FirstTime]);
    expect(rejection(user: $returning))->toBe(CouponRejection::FirstTimeOnly)
        ->and(rejection())->toBeNull();

    Coupon::query()->update(['audience' => CouponAudience::Returning]);
    expect(rejection())->toBe(CouponRejection::ReturningOnly)
        ->and(rejection(user: $returning))->toBeNull();
});

it('only applies fixed coupons in their currency', function () {
    coupon(['type' => CouponType::Fixed, 'value' => 50000, 'currency' => 'BDT']);

    expect(rejection())->toBe(CouponRejection::Currency)
        ->and(rejection(currency: 'BDT'))->toBeNull();
});

it('keeps non-combinable coupons out of the early-bird period', function () {
    coupon(['combinable_with_early_bird' => false]);

    expect(rejection(EB))->toBe(CouponRejection::EarlyBird)
        ->and(rejection(REG))->toBeNull()
        ->and(rejection(LATE))->toBeNull();

    Coupon::query()->update(['combinable_with_early_bird' => true]);
    expect(rejection(EB))->toBeNull();
});

it('gives a readable message for every rejection', function (CouponRejection $reason) {
    expect($reason->message(['date' => 'x', 'count' => 2, 'categories' => 'x', 'currency' => 'USD']))->not->toBe('')->not->toContain('_');
})->with(CouponRejection::cases());

// --- Guarantees ---------------------------------------------------------------

it('is deterministic and writes nothing', function () {
    coupon(['type' => CouponType::Percent, 'value' => 20, 'max_uses' => 5]);

    DB::enableQueryLog();
    $first = priceAt(EB, [test()->street->id => 2, test()->nature->id => 1], 'SAVE');
    $second = priceAt(EB, [test()->street->id => 2, test()->nature->id => 1], 'SAVE');
    $writes = collect(DB::getQueryLog())->filter(fn (array $query) => preg_match('/^\s*(insert|update|delete)/i', $query['query']));

    expect($first->toArray())->toBe($second->toArray())
        ->and($writes)->toHaveCount(0);
});
