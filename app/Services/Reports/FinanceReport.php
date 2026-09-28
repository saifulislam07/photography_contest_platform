<?php

namespace App\Services\Reports;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Models\Category;
use App\Models\Coupon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Revenue figures for a date range (edition-agnostic, all amounts in minor
 * units and never mixed across currencies).
 *
 * - Gross: orders *paid* in the range (including ones refunded later).
 * - Refunds: refunds that *succeeded* in the range.
 * - Net = gross − refunds, per currency.
 */
class FinanceReport
{
    /** Order statuses that once took money. */
    public const PAID_STATUSES = [OrderStatus::Paid, OrderStatus::PartiallyRefunded, OrderStatus::Refunded];

    public readonly CarbonImmutable $from;

    public readonly CarbonImmutable $to;

    public function __construct(CarbonImmutable $from, CarbonImmutable $to)
    {
        $this->from = $from->startOfDay();
        $this->to = $to->endOfDay();
    }

    /**
     * @return list<array{currency: string, orders: int, gross: int, discount: int, refunds: int, net: int}>
     */
    public function totals(): array
    {
        $refunds = collect($this->refundsByCurrency())->keyBy('currency');

        return $this->rows($this->paidOrders()
            ->selectRaw('orders.currency, count(*) as orders, sum(orders.total) as gross, sum(orders.discount) as discount')
            ->groupBy('orders.currency')
            ->orderBy('orders.currency'))
            ->map(function (array $row) use ($refunds) {
                $refunded = (int) ($refunds[$row['currency']]['amount'] ?? 0);

                return [...$row, 'refunds' => $refunded, 'net' => $row['gross'] - $refunded];
            })
            // A currency with refunds but no sales in the range still shows up.
            ->concat($refunds->reject(fn ($r, $currency) => $this->paidOrders()->where('orders.currency', $currency)->exists())
                ->map(fn (array $r) => ['currency' => $r['currency'], 'orders' => 0, 'gross' => 0, 'discount' => 0, 'refunds' => $r['amount'], 'net' => -$r['amount']])
                ->values())
            ->values()->all();
    }

    /**
     * @return list<array{day: string, currency: string, orders: int, gross: int}>
     */
    public function byDay(): array
    {
        return $this->rows($this->paidOrders()
            ->selectRaw('DATE(orders.paid_at) as day, orders.currency, count(*) as orders, sum(orders.total) as gross')
            ->groupBy('day', 'orders.currency')
            ->orderBy('day'))->all();
    }

    /**
     * @return list<array{gateway: string, currency: string, orders: int, gross: int}>
     */
    public function byGateway(): array
    {
        return $this->rows($this->paidOrders()
            ->leftJoin('payments', fn ($join) => $join->on('payments.order_id', '=', 'orders.id')->where('payments.status', PaymentStatus::Succeeded->value))
            ->selectRaw("COALESCE(payments.gateway, 'free') as gateway, orders.currency, count(distinct orders.id) as orders, sum(orders.total) as gross")
            ->groupBy('gateway', 'orders.currency')
            ->orderByDesc('gross'))->all();
    }

    /**
     * @return list<array{country: string, currency: string, orders: int, gross: int}>
     */
    public function byCountry(): array
    {
        return $this->rows($this->paidOrders()
            ->join('users', 'users.id', '=', 'orders.user_id')
            ->selectRaw("COALESCE(users.country, '—') as country, orders.currency, count(*) as orders, sum(orders.total) as gross")
            ->groupBy('country', 'orders.currency')
            ->orderByDesc('gross'))->all();
    }

    /**
     * Entry fees per category, before order-level discounts.
     *
     * @return list<array{category: string, currency: string, entries: int, gross: int}>
     */
    public function byCategory(): array
    {
        $rows = $this->rows($this->paidOrders()
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->join('entries', 'entries.id', '=', 'order_items.entry_id')
            ->selectRaw('entries.category_id, orders.currency, count(*) as entries, sum(order_items.amount) as gross')
            ->groupBy('entries.category_id', 'orders.currency')
            ->orderByDesc('gross'));

        $names = Category::query()->whereIn('id', $rows->pluck('category_id'))->get()->mapWithKeys(fn (Category $c) => [$c->id => $c->name]);

        return $rows->map(fn (array $row) => [
            'category' => (string) ($names[$row['category_id']] ?? '#'.$row['category_id']),
            'currency' => $row['currency'],
            'entries' => $row['entries'],
            'gross' => $row['gross'],
        ])->all();
    }

    /**
     * @return list<array{coupon: string, currency: string, orders: int, discount: int, gross: int}>
     */
    public function byCoupon(): array
    {
        $rows = $this->rows($this->paidOrders()
            ->whereNotNull('orders.coupon_id')
            ->selectRaw('orders.coupon_id, orders.currency, count(*) as orders, sum(orders.discount) as discount, sum(orders.total) as gross')
            ->groupBy('orders.coupon_id', 'orders.currency')
            ->orderByDesc('discount'));

        $codes = Coupon::query()->whereIn('id', $rows->pluck('coupon_id'))->pluck('code', 'id');

        return $rows->map(fn (array $row) => [
            'coupon' => (string) ($codes[$row['coupon_id']] ?? '#'.$row['coupon_id']),
            'currency' => $row['currency'],
            'orders' => $row['orders'],
            'discount' => $row['discount'],
            'gross' => $row['gross'],
        ])->all();
    }

    /**
     * @return list<array{currency: string, count: int, amount: int}>
     */
    public function refundsByCurrency(): array
    {
        return $this->rows($this->refunds()
            ->selectRaw('refunds.currency, count(*) as count, sum(refunds.amount) as amount')
            ->groupBy('refunds.currency'))->all();
    }

    /**
     * Base query: orders paid in the range.
     */
    public function paidOrders(): Builder
    {
        return DB::table('orders')
            ->whereIn('orders.status', array_map(fn (OrderStatus $s) => $s->value, self::PAID_STATUSES))
            ->whereBetween('orders.paid_at', [$this->from, $this->to]);
    }

    /**
     * Base query: refunds that succeeded in the range.
     */
    public function refunds(): Builder
    {
        return DB::table('refunds')
            ->where('refunds.status', RefundStatus::Succeeded->value)
            ->whereBetween('refunds.processed_at', [$this->from, $this->to]);
    }

    /**
     * Rows as arrays, numeric columns as ints.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function rows(Builder $query): Collection
    {
        return $query->get()->map(fn (object $row): array => $this->normalise($row))->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function normalise(object $row): array
    {
        $values = get_object_vars($row);

        foreach (['orders', 'gross', 'discount', 'entries', 'count', 'amount', 'category_id', 'coupon_id'] as $key) {
            if (array_key_exists($key, $values)) {
                $values[$key] = (int) $values[$key];
            }
        }

        return $values;
    }
}
