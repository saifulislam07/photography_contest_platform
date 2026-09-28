<?php

namespace App\Services\Reports;

use App\Data\Money;
use App\Enums\ExportType;
use App\Enums\PaymentStatus;
use App\Models\Entry;
use App\Models\Export;
use App\Models\Order;
use App\Models\Refund;
use App\Services\Entries\EntryFilters;
use Carbon\CarbonImmutable;
use Generator;

/**
 * Header and rows for each export type. Amounts come twice: in major units
 * (for spreadsheets) and in minor units (exact).
 */
class ExportRows
{
    public function __construct(private readonly EntryFilters $entryFilters)
    {
        //
    }

    /**
     * @return list<string>
     */
    public function header(Export $export): array
    {
        return match ($export->type) {
            ExportType::FinanceSummary => ['Section', 'Group', 'Currency', 'Count', 'Amount', 'Amount (minor units)'],
            ExportType::Orders => ['Order', 'Paid at (UTC)', 'Status', 'Name', 'Email', 'Country', 'Currency', 'Subtotal', 'Discount', 'Total', 'Total (minor units)', 'Coupon', 'Gateway', 'Entries'],
            ExportType::Refunds => ['Order', 'Processed at (UTC)', 'Currency', 'Amount', 'Amount (minor units)', 'Reason', 'Gateway refund id'],
            ExportType::Entries => ['Code', 'Title', 'Category', 'Status', 'Name', 'Email', 'Country', 'AI declaration', 'Images', 'Submitted at (UTC)', 'Reason'],
        };
    }

    /**
     * @return Generator<int, list<string|int|float|null>>
     */
    public function rows(Export $export): Generator
    {
        return match ($export->type) {
            ExportType::FinanceSummary => $this->summary($this->report($export)),
            ExportType::Orders => $this->orders($this->report($export)),
            ExportType::Refunds => $this->refunds($this->report($export)),
            ExportType::Entries => $this->entries((array) $export->filters),
        };
    }

    public function report(Export $export): FinanceReport
    {
        $filters = (array) $export->filters;

        return new FinanceReport(
            CarbonImmutable::parse($filters['from'] ?? now()->subDays(29)->toDateString()),
            CarbonImmutable::parse($filters['to'] ?? now()->toDateString()),
        );
    }

    /**
     * @return Generator<int, list<string|int|float|null>>
     */
    private function summary(FinanceReport $report): Generator
    {
        $line = fn (string $section, string $group, string $currency, int $count, int $amount) => [
            $section, $group, $currency, $count, (new Money($amount, $currency))->toMajor(), $amount,
        ];

        foreach ($report->totals() as $row) {
            yield $line('Gross', 'All', $row['currency'], $row['orders'], $row['gross']);
            yield $line('Discounts', 'All', $row['currency'], $row['orders'], $row['discount']);
            yield $line('Refunds', 'All', $row['currency'], 0, $row['refunds']);
            yield $line('Net', 'All', $row['currency'], $row['orders'], $row['net']);
        }

        foreach ($report->byDay() as $row) {
            yield $line('By day', $row['day'], $row['currency'], $row['orders'], $row['gross']);
        }

        foreach ($report->byGateway() as $row) {
            yield $line('By gateway', $row['gateway'], $row['currency'], $row['orders'], $row['gross']);
        }

        foreach ($report->byCountry() as $row) {
            yield $line('By country', $row['country'], $row['currency'], $row['orders'], $row['gross']);
        }

        foreach ($report->byCategory() as $row) {
            yield $line('By category (before discounts)', $row['category'], $row['currency'], $row['entries'], $row['gross']);
        }

        foreach ($report->byCoupon() as $row) {
            yield $line('Coupon discounts', $row['coupon'], $row['currency'], $row['orders'], $row['discount']);
        }
    }

    /**
     * @return Generator<int, list<string|int|float|null>>
     */
    private function orders(FinanceReport $report): Generator
    {
        $ids = $report->paidOrders()->orderBy('orders.paid_at')->pluck('orders.id');

        foreach ($ids->chunk(500) as $chunk) {
            $orders = Order::query()->whereIn('id', $chunk)->orderBy('paid_at')
                ->with(['user:id,name,email,country', 'coupon:id,code', 'payments' => fn ($q) => $q->where('status', PaymentStatus::Succeeded)])
                ->withCount('items')->get();

            foreach ($orders as $order) {
                $money = fn (int $amount) => (new Money($amount, $order->currency))->toMajor();

                yield [
                    $order->number, $order->paid_at?->utc()->format('Y-m-d H:i:s'), $order->status->label(),
                    $order->user->name, $order->user->email, $order->user->country, $order->currency,
                    $money((int) $order->subtotal), $money((int) $order->discount), $money((int) $order->total), (int) $order->total,
                    $order->coupon?->code, $order->payments->first()->gateway ?? 'free', (int) $order->getAttribute('items_count'),
                ];
            }
        }
    }

    /**
     * @return Generator<int, list<string|int|float|null>>
     */
    private function refunds(FinanceReport $report): Generator
    {
        $ids = $report->refunds()->orderBy('refunds.processed_at')->pluck('refunds.id');

        foreach ($ids->chunk(500) as $chunk) {
            foreach (Refund::query()->whereIn('id', $chunk)->orderBy('processed_at')->with('order:id,number')->get() as $refund) {
                yield [
                    $refund->order->number, $refund->processed_at?->utc()->format('Y-m-d H:i:s'), $refund->currency,
                    (new Money((int) $refund->amount, $refund->currency))->toMajor(), (int) $refund->amount,
                    $refund->reason, $refund->gateway_refund_id,
                ];
            }
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Generator<int, list<string|int|float|null>>
     */
    private function entries(array $filters): Generator
    {
        $query = $this->entryFilters->query($filters)
            ->with(['user:id,name,email,country', 'category'])
            ->withCount('images')
            ->orderBy('entries.id');

        foreach ($query->lazyById(500, 'entries.id', 'id') as $entry) {
            /** @var Entry $entry */
            yield [
                $entry->code, $entry->title, $entry->category->name, $entry->status->value,
                $entry->user->name, $entry->user->email, $entry->user->country, $entry->ai_declaration->value,
                (int) $entry->getAttribute('images_count'), $entry->submitted_at?->utc()->format('Y-m-d H:i:s'), $entry->rejection_reason,
            ];
        }
    }
}
