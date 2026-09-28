<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

require_once __DIR__.'/../Emails/EmailTestSupport.php';

/*
 * Helpers for the Phase 13 admin tests (loaded with require_once).
 */

function opsStaff(Role $role): User
{
    return User::factory()->withRole($role)->withTwoFactor()->create();
}

function fakePrivateMedia(): void
{
    Storage::fake('s3_private');
    Storage::disk('s3_private')->buildTemporaryUrlsUsing(fn (string $path) => "https://signed.test/{$path}");
}

/**
 * A paid order written straight to the database (no gateway round trip).
 *
 * @param  list<Entry>  $entries
 */
function paidOrderFor(User $user, Edition $edition, array $entries = [], string $currency = 'BDT', int $total = 100000, ?Carbon $paidAt = null, string $gateway = 'sslcommerz', int $discount = 0, ?int $couponId = null): Order
{
    $order = Order::query()->forceCreate([
        'number' => 'PC'.Str::upper(Str::random(8)),
        'user_id' => $user->id,
        'edition_id' => $edition->id,
        'currency' => $currency,
        'subtotal' => $total + $discount,
        'discount' => $discount,
        'total' => $total,
        'coupon_id' => $couponId,
        'status' => OrderStatus::Paid,
        'price_snapshot' => [],
        'paid_at' => $paidAt ?? now(),
    ]);

    foreach ($entries as $entry) {
        $order->items()->create(['entry_id' => $entry->id, 'amount' => intdiv($total + $discount, max(1, count($entries)))]);
    }

    if ($total > 0) {
        Payment::query()->forceCreate([
            'order_id' => $order->id,
            'gateway' => $gateway,
            'gateway_transaction_id' => Str::uuid()->toString(),
            'amount' => $total,
            'currency' => $currency,
            'status' => PaymentStatus::Succeeded,
        ]);
    }

    return $order;
}
