<?php

require_once __DIR__.'/../Operations/OperationsTestSupport.php';

use App\Enums\EditionPhase;
use App\Enums\EntryStatus;
use App\Enums\RefundStatus;
use App\Enums\Role;
use App\Models\Cart;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\Refund;
use App\Models\User;
use App\Models\UserAttribution;
use Illuminate\Support\Carbon;

/*
 * A small, fully known season for the analytics tests (loaded with require_once).
 * "Now" is 10 April 2026; the 2026 edition (Asia/Dhaka, UTC+6) was announced on
 * 1 January, its entries closed on 1 April 00:00 local (31 March 18:00 UTC).
 *
 * - alice (BD, came from a Facebook campaign): 2 Street entries, paid USD 30.00 with
 *   coupon EARLY (5.00 off) by card on 1 Feb;
 * - bob (US): 1 Nature entry, paid BDT 1,500 by SSLCommerz on 30 Mar 20:00 UTC —
 *   already 31 Mar in Dhaka;
 * - carol (BD): a Street draft in her cart, never paid;
 * - dave (IN): registered, never verified, nothing else;
 * - erin (GB): registered in 2024, paid in 2025 too (returning): 1 Nature entry, USD 15.00
 *   on 1 Mar, USD 5.00 refunded on 5 Mar;
 * - a staff account created in the season, which never counts.
 */

/**
 * @return array{edition: Edition, previous: Edition, street: Category, nature: Category, alice: User, bob: User, carol: User, dave: User, erin: User}
 */
function analyticsSeason(): array
{
    Carbon::setTestNow('2026-04-10 12:00:00');

    $previous = Edition::factory()->create(['year' => 2025, 'name' => 'Photo Awards 2025', 'default_currency' => 'USD']);
    $previous->phaseWindows()->create(['phase' => EditionPhase::Closed, 'starts_at' => '2025-03-31 18:00:00']);
    $edition = Edition::factory()->create(['year' => 2026, 'name' => 'Photo Awards 2026', 'default_currency' => 'USD']);
    $edition->phaseWindows()->create(['phase' => EditionPhase::Announced, 'starts_at' => '2025-12-31 18:00:00']);
    $edition->phaseWindows()->create(['phase' => EditionPhase::EarlyBird, 'starts_at' => '2026-01-14 18:00:00']);
    $edition->phaseWindows()->create(['phase' => EditionPhase::Closed, 'starts_at' => '2026-03-31 18:00:00']);

    $street = Category::factory()->for($edition)->create(['name' => 'Street', 'slug' => 'street']);
    $nature = Category::factory()->for($edition)->create(['name' => 'Nature', 'slug' => 'nature']);
    $oldCategory = Category::factory()->for($previous)->create(['name' => 'Open', 'slug' => 'open']);

    $user = fn (string $name, string $country, string $registered, bool $verified = true) => User::factory()->create([
        'name' => ucfirst($name), 'email' => "{$name}@example.org", 'country' => $country,
        'created_at' => $registered, 'email_verified_at' => $verified ? $registered : null,
    ]);
    $entry = fn (User $owner, Category $category, string $created, EntryStatus $status = EntryStatus::Submitted) => tap(
        Entry::factory()->for($owner)->for($category)->status($status)->create(),
        fn (Entry $e) => $e->forceFill(['created_at' => $created])->save(),
    );

    $alice = $user('alice', 'BD', '2026-01-10 08:00:00');
    UserAttribution::query()->create(['user_id' => $alice->id, 'source' => 'facebook', 'medium' => 'social', 'campaign' => 'spring']);
    $bob = $user('bob', 'US', '2026-02-01 09:00:00');
    $carol = $user('carol', 'BD', '2026-02-10 09:00:00');
    $dave = $user('dave', 'IN', '2026-02-15 09:00:00', verified: false);
    $erin = $user('erin', 'GB', '2024-06-01 09:00:00');
    User::factory()->withRole(Role::ContestManager)->create(['created_at' => '2026-01-20 09:00:00', 'country' => 'BD']);

    $coupon = Coupon::factory()->create(['edition_id' => $edition->id, 'code' => 'EARLY']);
    $a1 = $entry($alice, $street, '2026-01-30 10:00:00');
    $a2 = $entry($alice, $street, '2026-01-31 10:00:00');
    paidOrderFor($alice, $edition, [$a1, $a2], 'USD', 3000, Carbon::parse('2026-02-01 10:00:00'), 'stripe', 500, $coupon->id);

    $b1 = $entry($bob, $nature, '2026-03-29 10:00:00');
    paidOrderFor($bob, $edition, [$b1], 'BDT', 150000, Carbon::parse('2026-03-30 20:00:00'), 'sslcommerz');

    $c1 = $entry($carol, $street, '2026-02-11 10:00:00', EntryStatus::Draft);
    $cart = Cart::query()->forceCreate(['user_id' => $carol->id, 'edition_id' => $edition->id]);
    $cart->items()->create(['entry_id' => $c1->id]);

    $old = Entry::factory()->for($erin)->for($oldCategory)->status(EntryStatus::Submitted)->create();
    paidOrderFor($erin, $previous, [$old], 'USD', 1500, Carbon::parse('2025-02-01 10:00:00'), 'stripe');
    $e1 = $entry($erin, $nature, '2026-02-28 10:00:00');
    $order = paidOrderFor($erin, $edition, [$e1], 'USD', 1500, Carbon::parse('2026-03-01 10:00:00'), 'stripe');
    Refund::query()->forceCreate([
        'order_id' => $order->id, 'payment_id' => $order->payments()->value('id'), 'amount' => 500, 'currency' => 'USD',
        'reason' => 'Duplicate', 'status' => RefundStatus::Succeeded, 'processed_at' => '2026-03-05 10:00:00',
    ]);

    return compact('edition', 'previous', 'street', 'nature', 'alice', 'bob', 'carol', 'dave', 'erin');
}
