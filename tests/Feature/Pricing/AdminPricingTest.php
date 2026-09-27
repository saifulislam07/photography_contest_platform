<?php

use App\Actions\Editions\CloneEdition;
use App\Enums\CouponType;
use App\Enums\EditionPhase;
use App\Enums\PricingModel;
use App\Enums\Role;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\CouponRedemption;
use App\Models\Edition;
use App\Models\FeeTier;
use App\Models\User;

beforeEach(function () {
    $this->edition = Edition::factory()->create(['timezone' => 'Asia/Dhaka']);
    $this->category = Category::factory()->for($this->edition)->create();
    $this->admin = User::factory()->withRole(Role::SuperAdmin)->withTwoFactor()->create();
});

function tierRow(string $phase, array $prices, string $model = 'per_entry', ?int $categoryId = null, bool $default = true): array
{
    return ['phase' => $phase, 'default' => $default ? '1' : '0', 'category_id' => $categoryId, 'pricing_model' => $model, 'prices' => $prices];
}

// --- Fee tiers ----------------------------------------------------------------

it('shows the fee editor with a row per period', function () {
    $this->actingAs($this->admin)->get(route('admin.editions.fees.edit', $this->edition))
        ->assertOk()
        ->assertSee('Early bird')
        ->assertSee('Regular')
        ->assertSee('Late');
});

it('saves fee tiers in minor units and replaces the old ones', function () {
    $this->actingAs($this->admin)->put(route('admin.editions.fees.update', $this->edition), ['tiers' => [
        tierRow('early_bird', ['USD' => ['first_entry' => '20'], 'BDT' => ['first_entry' => '1000']]),
        tierRow('regular', ['USD' => ['first_entry' => '30', 'additional_entry' => '12.50'], 'BDT' => ['first_entry' => '1500', 'additional_entry' => '800']], 'per_category_first_plus_additional'),
        tierRow('regular', ['USD' => ['first_entry' => '10'], 'BDT' => ['first_entry' => '500']], categoryId: $this->category->id, default: false),
        tierRow('late', []), // no prices = no tier
        tierRow('late', ['USD' => ['first_entry' => '99']], categoryId: null, default: false), // blank extra row is skipped
    ]])->assertSessionHasNoErrors();

    $regular = FeeTier::query()->where('phase', EditionPhase::Regular)->whereNull('category_id')->sole();

    expect(FeeTier::count())->toBe(3)
        ->and($regular->pricing_model)->toBe(PricingModel::PerCategoryFirstPlusAdditional)
        ->and($regular->prices['USD'])->toBe(['first_entry' => 3000, 'additional_entry' => 1250])
        ->and(FeeTier::query()->where('category_id', $this->category->id)->sole()->prices['BDT']['first_entry'])->toBe(50000);

    // Saving again replaces everything.
    $this->put(route('admin.editions.fees.update', $this->edition), ['tiers' => [
        tierRow('regular', ['USD' => ['first_entry' => '25'], 'BDT' => ['first_entry' => '1200']]),
    ]]);
    expect(FeeTier::count())->toBe(1);
});

it('requires every price the pricing model needs, in every currency', function () {
    $this->actingAs($this->admin)->put(route('admin.editions.fees.update', $this->edition), ['tiers' => [
        tierRow('regular', ['USD' => ['first_entry' => '25', 'bundle_size' => '5']], 'bundle'),
    ]])->assertSessionHasErrors(['tiers.0.prices.USD.bundle_price', 'tiers.0.prices.BDT.first_entry']);

    expect(FeeTier::count())->toBe(0);
});

it('rejects two fees for the same category and period, and categories of other editions', function () {
    $foreign = Category::factory()->create();

    $this->actingAs($this->admin)->put(route('admin.editions.fees.update', $this->edition), ['tiers' => [
        tierRow('regular', ['USD' => ['first_entry' => '1'], 'BDT' => ['first_entry' => '1']], categoryId: $this->category->id, default: false),
        tierRow('regular', ['USD' => ['first_entry' => '2'], 'BDT' => ['first_entry' => '2']], categoryId: $this->category->id, default: false),
    ]])->assertSessionHasErrors('tiers.1.category_id');

    $this->put(route('admin.editions.fees.update', $this->edition), ['tiers' => [
        tierRow('regular', ['USD' => ['first_entry' => '1'], 'BDT' => ['first_entry' => '1']], categoryId: $foreign->id, default: false),
    ]])->assertSessionHasErrors('tiers.0.category_id');
});

it('only lets people who can edit editions change fees', function () {
    $finance = User::factory()->withRole(Role::Finance)->withTwoFactor()->create();

    $this->actingAs($finance)->put(route('admin.editions.fees.update', $this->edition), ['tiers' => []])->assertForbidden();
});

it('copies fee tiers but not coupons when an edition is cloned', function () {
    FeeTier::factory()->for($this->edition)->phase(EditionPhase::Regular)->create();
    FeeTier::factory()->for($this->edition)->phase(EditionPhase::Regular)->create(['category_id' => $this->category->id]);
    Coupon::factory()->for($this->edition)->create();

    $clone = app(CloneEdition::class)->handle($this->edition);
    $clonedCategory = $clone->categories()->sole();

    expect($clone->feeTiers()->count())->toBe(2)
        ->and($clone->feeTiers()->whereNotNull('category_id')->sole()->category_id)->toBe($clonedCategory->id)
        ->and($clone->coupons()->count())->toBe(0);
});

// --- Coupons ------------------------------------------------------------------

function couponPayload(array $overrides = []): array
{
    return [
        'code' => 'spring-25', 'type' => 'percent', 'value' => '25', 'audience' => 'anyone',
        'combinable_with_early_bird' => '1', 'is_active' => '1', 'country_codes_text' => '', ...$overrides,
    ];
}

it('creates coupons with upper-case codes and local dates stored in UTC', function () {
    $this->actingAs($this->admin)->post(route('admin.editions.coupons.store', $this->edition), couponPayload([
        'starts_at' => '2030-02-01T00:00', 'country_codes_text' => 'bd, in', 'category_ids' => [$this->category->id], 'min_entries' => 2,
    ]))->assertRedirect(route('admin.editions.coupons.index', $this->edition));

    $coupon = Coupon::sole();

    expect($coupon->code)->toBe('SPRING-25')
        ->and($coupon->starts_at->toDateTimeString())->toBe('2030-01-31 18:00:00') // Dhaka is UTC+6
        ->and($coupon->country_codes)->toBe(['BD', 'IN'])
        ->and($coupon->category_ids)->toBe([$this->category->id]);
});

it('stores fixed amounts in minor units and requires their currency', function () {
    $this->actingAs($this->admin)->post(route('admin.editions.coupons.store', $this->edition), couponPayload(['type' => 'fixed', 'value' => '12.50']))
        ->assertSessionHasErrors('currency');

    $this->post(route('admin.editions.coupons.store', $this->edition), couponPayload(['type' => 'fixed', 'value' => '12.50', 'currency' => 'USD']));

    expect(Coupon::sole()->value)->toBe(1250)->and(Coupon::sole()->summary())->toBe('USD 12.50 off');
});

it('validates codes and percentages', function () {
    Coupon::factory()->for($this->edition)->create(['code' => 'TAKEN']);

    $this->actingAs($this->admin)->post(route('admin.editions.coupons.store', $this->edition), couponPayload(['code' => 'taken']))->assertSessionHasErrors('code');
    $this->post(route('admin.editions.coupons.store', $this->edition), couponPayload(['code' => 'has space']))->assertSessionHasErrors('code');
    $this->post(route('admin.editions.coupons.store', $this->edition), couponPayload(['value' => '120']))->assertSessionHasErrors('value');
    $this->post(route('admin.editions.coupons.store', $this->edition), couponPayload(['country_codes_text' => 'XX']))->assertSessionHasErrors('country_codes.0');
});

it('updates coupons, and refuses to delete used ones', function () {
    $coupon = Coupon::factory()->for($this->edition)->create(['code' => 'OLD']);

    $this->actingAs($this->admin)->put(route('admin.editions.coupons.update', [$this->edition, $coupon]), couponPayload(['code' => 'OLD', 'value' => '40']))
        ->assertSessionHasNoErrors();
    expect($coupon->fresh()->value)->toBe(40);

    CouponRedemption::create(['coupon_id' => $coupon->id, 'user_id' => $this->admin->id, 'amount' => 500, 'currency' => 'USD']);
    $this->delete(route('admin.editions.coupons.destroy', [$this->edition, $coupon]))->assertSessionHas('error');
    expect(Coupon::count())->toBe(1);

    $unused = Coupon::factory()->for($this->edition)->create();
    $this->delete(route('admin.editions.coupons.destroy', [$this->edition, $unused]));
    expect(Coupon::count())->toBe(1);
});

it('hides coupons of other editions', function () {
    $foreign = Coupon::factory()->create();

    $this->actingAs($this->admin)->get(route('admin.editions.coupons.edit', [$this->edition, $foreign]))->assertNotFound();
});

it('bulk-generates unique single-use codes and exports them as CSV', function () {
    $this->actingAs($this->admin)->post(route('admin.editions.coupons.bulk.store', $this->edition), [
        'count' => 25, 'prefix' => 'press', 'type' => 'free_entries', 'value' => '1', 'audience' => 'anyone',
        'combinable_with_early_bird' => '1', 'is_active' => '1', 'country_codes_text' => '',
    ])->assertSessionHasNoErrors();

    $coupons = Coupon::all();
    $batch = $coupons->first()->batch;

    expect($coupons)->toHaveCount(25)
        ->and($coupons->pluck('code')->unique())->toHaveCount(25)
        ->and($coupons->every(fn (Coupon $c) => str_starts_with($c->code, 'PRESS-') && $c->max_uses === 1 && $c->type === CouponType::FreeEntries))->toBeTrue()
        ->and($coupons->pluck('batch')->unique()->all())->toBe([$batch]);

    $csv = $this->get(route('admin.editions.coupons.export', [$this->edition, 'batch' => $batch]))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->streamedContent();

    expect(substr_count(trim($csv), "\n"))->toBe(25)->and($csv)->toContain('code,type,value');
});

it('reports redemptions per coupon', function () {
    $coupon = Coupon::factory()->for($this->edition)->create(['code' => 'REPORT']);
    CouponRedemption::create(['coupon_id' => $coupon->id, 'user_id' => $this->admin->id, 'amount' => 1250, 'currency' => 'USD']);

    $this->actingAs($this->admin)->get(route('admin.editions.coupons.show', [$this->edition, $coupon]))
        ->assertOk()
        ->assertSee('USD 12.50')
        ->assertSee($this->admin->email);

    $this->get(route('admin.editions.coupons.index', $this->edition))->assertOk()->assertSee('REPORT');
});

it('lets finance manage coupons but not support', function () {
    $finance = User::factory()->withRole(Role::Finance)->withTwoFactor()->create();
    $support = User::factory()->withRole(Role::Support)->withTwoFactor()->create();

    $this->actingAs($finance)->get(route('admin.editions.coupons.index', $this->edition))->assertOk();
    $this->actingAs($support)->get(route('admin.editions.coupons.index', $this->edition))->assertForbidden();
});
