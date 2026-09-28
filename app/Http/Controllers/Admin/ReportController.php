<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ExportType;
use App\Http\Controllers\Controller;
use App\Jobs\GenerateExport;
use App\Models\Export;
use App\Services\Reports\FinanceReport;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Admin → Reports: revenue for a date range by day, currency, gateway,
 * country, category and coupon; refunds and net. Exports run on the queue.
 */
class ReportController extends Controller
{
    public function index(Request $request): View
    {
        [$from, $to] = $this->range($request);
        $report = new FinanceReport($from, $to);

        return view('admin::reports.index', [
            'from' => $from,
            'to' => $to,
            'totals' => $report->totals(),
            'byDay' => $this->series($report->byDay(), $from, $to),
            'byGateway' => $report->byGateway(),
            'byCountry' => $report->byCountry(),
            'byCategory' => $report->byCategory(),
            'byCoupon' => $report->byCoupon(),
            'refunds' => $report->refunds()->join('orders', 'orders.id', '=', 'refunds.order_id')
                ->select('refunds.*', 'orders.number')->orderByDesc('refunds.processed_at')->limit(50)->get(),
            'types' => ExportType::finance(),
        ]);
    }

    public function export(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_map(fn (ExportType $t) => $t->value, ExportType::finance()))],
            'format' => ['required', Rule::in(array_keys(Export::FORMATS))],
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);

        $export = Export::query()->create([
            'user_id' => $request->user()?->id,
            'type' => ExportType::from($data['type']),
            'format' => $data['format'],
            'filters' => ['from' => CarbonImmutable::parse($data['from'])->toDateString(), 'to' => CarbonImmutable::parse($data['to'])->toDateString()],
        ]);

        GenerateExport::dispatch($export);

        return redirect()->route('admin.exports.index')->with('status', 'The export is being generated — we will email you when it is ready.');
    }

    /**
     * Gross per currency for every day of the range (months for ranges over
     * 120 days), gaps filled with zero so the chart shows real time.
     *
     * @param  list<array{day: string, currency: string, orders: int, gross: int}>  $rows
     * @return array<string, list<array{label: string, gross: int}>>
     */
    private function series(array $rows, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $monthly = $from->diffInDays($to) > 120;
        $format = $monthly ? 'Y-m' : 'Y-m-d';
        $buckets = [];

        for ($day = $from->startOfDay(); $day->lessThanOrEqualTo($to); $day = $monthly ? $day->addMonthNoOverflow()->startOfMonth() : $day->addDay()) {
            $buckets[$day->format($format)] = 0;
        }

        $series = [];

        foreach (collect($rows)->groupBy('currency') as $currency => $days) {
            $totals = $buckets;

            foreach ($days as $row) {
                $key = CarbonImmutable::parse($row['day'])->format($format);
                $totals[$key] = ($totals[$key] ?? 0) + $row['gross'];
            }

            $series[(string) $currency] = collect($totals)->map(fn (int $gross, string $key) => [
                'label' => CarbonImmutable::parse($monthly ? "{$key}-01" : $key)->format($monthly ? 'M Y' : 'j M'),
                'gross' => $gross,
            ])->values()->all();
        }

        return $series;
    }

    /**
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function range(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return [
            isset($data['from']) ? CarbonImmutable::parse($data['from']) : CarbonImmutable::now()->subDays(29),
            isset($data['to']) ? CarbonImmutable::parse($data['to']) : CarbonImmutable::now(),
        ];
    }
}
