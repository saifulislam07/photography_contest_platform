<?php

namespace App\Services\Payments;

use App\Models\Edition;
use Illuminate\Support\Facades\DB;

/**
 * Human-readable, gap-free order numbers per edition year: PC27-000123.
 * The counter row is locked, so parallel checkouts never share a number.
 * Call inside the checkout transaction.
 */
class OrderNumbers
{
    public function next(Edition $edition): string
    {
        $prefix = config('payments.order_number_prefix', 'PC').substr((string) $edition->year, -2);

        DB::table('order_sequences')->insertOrIgnore(['prefix' => $prefix, 'last_number' => 0]);

        $current = (int) DB::table('order_sequences')->where('prefix', $prefix)->lockForUpdate()->value('last_number');
        DB::table('order_sequences')->where('prefix', $prefix)->update(['last_number' => $current + 1]);

        return sprintf('%s-%06d', $prefix, $current + 1);
    }
}
