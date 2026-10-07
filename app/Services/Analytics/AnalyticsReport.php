<?php

namespace App\Services\Analytics;

use App\Data\Money;
use App\Models\Category;
use App\Models\DailyEditionStat;
use App\Models\Edition;
use App\Models\EditionStat;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The analytics dashboard's figures (Phase 23). Reads only the aggregate tables built
 * by `stats:build` — never entries, orders or users — so it stays fast however large an
 * edition grows. Every section is a flat list of rows, shared by the page and the CSVs.
 * Money is in minor units and never added across currencies.
 */
class AnalyticsReport
{
    /** Sections that can be downloaded as CSV. */
    public const SECTIONS = ['daily', 'cumulative', 'funnel', 'countries', 'currencies', 'gateways', 'coupons', 'categories', 'sources', 'campaigns'];

    /** How far the cumulative chart reaches before and after the deadline (days). */
    public const DAYS_BEFORE = 150;

    public const DAYS_AFTER = 7;

    public function snapshot(Edition $edition): ?EditionStat
    {
        return EditionStat::query()->where('edition_id', $edition->id)->first();
    }

    /**
     * Season totals: registrations, visitors, entries created (currency ''), and per currency
     * orders, paid entries, revenue, discounts, refunds and net.
     *
     * @return array{registrations: int, visitors: int, entries_created: int, entries_paid: int, orders: int, currencies: list<array{currency: string, orders: int, entries_paid: int, revenue: int, discount: int, refunds: int, refunded: int, net: int}>}
     */
    public function totals(Edition $edition): array
    {
        $rows = $this->grouped($edition, 'total');
        $plain = $rows->firstWhere('currency', '') ?? [];
        $currencies = $rows->where('currency', '!=', '')->map(fn (array $row) => [
            'currency' => $row['currency'],
            'orders' => $row['orders'],
            'entries_paid' => $row['entries_paid'],
            'revenue' => $row['revenue'],
            'discount' => $row['discount'],
            'refunds' => $row['refunds'],
            'refunded' => $row['refunded'],
            'net' => $row['revenue'] - $row['refunded'],
        ])->sortByDesc('revenue')->values()->all();

        return [
            'registrations' => (int) ($plain['registrations'] ?? 0),
            'visitors' => (int) ($plain['visitors'] ?? 0),
            'entries_created' => (int) ($plain['entries_created'] ?? 0),
            'entries_paid' => (int) array_sum(array_column($currencies, 'entries_paid')),
            'orders' => (int) array_sum(array_column($currencies, 'orders')),
            'currencies' => $currencies,
        ];
    }

    /**
     * Cumulative paid entries per edition, aligned on days before the entry deadline
     * (day 0 = deadline day, negative = before): this edition and up to $previous earlier ones.
     *
     * @return list<array{edition: string, year: int, current: bool, deadline: string, points: list<array{x: int, y: int}>}>
     */
    public function cumulative(Edition $edition, int $previous = 3): array
    {
        $editions = Edition::query()->where('year', '<=', $edition->year)->orderByDesc('year')->limit($previous + 1)->get();
        $deadlines = EditionStat::query()->whereIn('edition_id', $editions->pluck('id'))->whereNotNull('deadline_on')->pluck('deadline_on', 'edition_id');

        $daily = DailyEditionStat::query()->whereIn('edition_id', $deadlines->keys())->where('dimension', 'total')->where('currency', '!=', '')
            ->selectRaw('edition_id, date, sum(entries_paid) as paid')->groupBy('edition_id', 'date')->orderBy('date')
            ->toBase()->get()->groupBy('edition_id');

        $series = [];

        foreach ($editions as $e) {
            if (! isset($deadlines[$e->id]) || (! $daily->has($e->id) && $e->id !== $edition->id)) {
                continue; // no deadline, or an earlier edition without paid entries
            }

            $deadline = CarbonImmutable::parse($deadlines[$e->id]);
            $total = 0;
            $points = [];

            foreach ($daily->get($e->id, collect()) as $row) {
                if ((int) $row->paid === 0) {
                    continue; // e.g. a day with refunds only
                }

                $total += (int) $row->paid;
                $x = (int) $deadline->diffInDays(CarbonImmutable::parse($row->date), false);

                if ($x > self::DAYS_AFTER) {
                    break;
                }

                // Entries paid before the window start count from its first day.
                $points[max($x, -self::DAYS_BEFORE)] = ['x' => max($x, -self::DAYS_BEFORE), 'y' => $total];
            }

            $series[] = [
                'edition' => $e->name,
                'year' => $e->year,
                'current' => $e->id === $edition->id,
                'deadline' => $deadline->toDateString(),
                'points' => array_values($points),
            ];
        }

        return $series;
    }

    /**
     * @return list<array{step: string, users: int, of_previous: float|null, of_registered: float|null}>
     */
    public function funnel(?EditionStat $stat): array
    {
        if ($stat === null) {
            return [];
        }

        $steps = [
            'Registered' => $stat->funnel_registered,
            'Verified email' => $stat->funnel_verified,
            'Started an entry' => $stat->funnel_drafted,
            'Added to cart' => $stat->funnel_carted,
            'Paid' => $stat->funnel_paid,
        ];
        $rows = [];
        $previous = null;

        foreach ($steps as $step => $users) {
            $rows[] = [
                'step' => $step,
                'users' => $users,
                'of_previous' => $previous ? round($users / $previous * 100, 1) : null,
                'of_registered' => $stat->funnel_registered > 0 ? round($users / $stat->funnel_registered * 100, 1) : null,
            ];
            $previous = $users;
        }

        return $rows;
    }

    /**
     * @return list<array{country: string, name: string, registrations: int, entries_created: int, entries_paid: int, revenue: array<string, int>}>
     */
    public function countries(Edition $edition): array
    {
        /** @var array<string, string> $names */
        $names = config('countries');

        return $this->byValue($edition, 'country')
            ->map(fn (array $row) => [
                'country' => $row['value'],
                'name' => $names[$row['value']] ?? ($row['value'] === StatsBuilder::UNKNOWN_COUNTRY ? 'Unknown' : $row['value']),
                'registrations' => $row['registrations'],
                'entries_created' => $row['entries_created'],
                'entries_paid' => $row['entries_paid'],
                'revenue' => $row['revenue'],
            ])
            ->sortByDesc(fn (array $row) => [$row['entries_paid'], $row['registrations']])->values()->all();
    }

    /**
     * @return list<array{gateway: string, label: string, currency: string, orders: int, revenue: int}>
     */
    public function gateways(Edition $edition): array
    {
        $label = fn (string $key) => $key === 'free' ? 'No payment (free)'
            : Str::before((string) config("payments.gateways.{$key}.label", Str::headline($key)), ' (');

        return $this->grouped($edition, 'gateway')
            ->map(fn (array $row) => ['gateway' => $row['value'], 'label' => $label($row['value']), 'currency' => $row['currency'], 'orders' => $row['orders'], 'revenue' => $row['revenue']])
            ->sortByDesc('revenue')->values()->all();
    }

    /**
     * Coupon performance: uses (paid orders), entries, discount given, revenue generated.
     *
     * @return list<array{coupon: string, currency: string, uses: int, entries_paid: int, discount: int, revenue: int}>
     */
    public function coupons(Edition $edition): array
    {
        return $this->grouped($edition, 'coupon')
            ->map(fn (array $row) => ['coupon' => $row['value'], 'currency' => $row['currency'], 'uses' => $row['orders'],
                'entries_paid' => $row['entries_paid'], 'discount' => $row['discount'], 'revenue' => $row['revenue']])
            ->sortByDesc('uses')->values()->all();
    }

    /**
     * @return list<array{category: string, entries_created: int, entries_paid: int, fees: array<string, int>}>
     */
    public function categories(Edition $edition): array
    {
        $rows = $this->byValue($edition, 'category');
        $names = Category::query()->whereIn('id', $rows->pluck('value')->map(fn ($id) => (int) $id))->get()
            ->mapWithKeys(fn (Category $c) => [(string) $c->id => (string) $c->name])->all();

        return $rows->map(fn (array $row) => [
            'category' => $names[$row['value']] ?? '#'.$row['value'],
            'entries_created' => $row['entries_created'],
            'entries_paid' => $row['entries_paid'],
            'fees' => $row['revenue'],
        ])->sortByDesc('entries_paid')->values()->all();
    }

    /**
     * Registrations and revenue by first-touch source (or campaign).
     *
     * @return list<array{value: string, registrations: int, orders: int, entries_paid: int, revenue: array<string, int>}>
     */
    public function attribution(Edition $edition, string $dimension): array
    {
        return $this->byValue($edition, $dimension)
            ->map(fn (array $row) => [
                'value' => $row['value'],
                'registrations' => $row['registrations'],
                'orders' => $row['orders'],
                'entries_paid' => $row['entries_paid'],
                'revenue' => $row['revenue'],
            ])
            ->sortByDesc(fn (array $row) => [$row['registrations'], $row['orders']])->values()->all();
    }

    /**
     * The season day by day (totals), for the daily CSV.
     *
     * @return list<array<string, int|string>>
     */
    public function daily(Edition $edition): array
    {
        return DailyEditionStat::query()->where('edition_id', $edition->id)->where('dimension', 'total')
            ->orderBy('date')->orderBy('currency')->get()
            ->map(fn (DailyEditionStat $row) => ['date' => $row->date->toDateString(), 'currency' => $row->currency]
                + $row->only(DailyEditionStat::METRICS))
            ->all();
    }

    /**
     * Rows of one section as flat CSV lines (money as decimal amounts).
     *
     * @return list<array<string, int|float|string|null>>
     */
    public function csv(Edition $edition, string $section): array
    {
        $money = fn (int $minor, string $currency) => $currency === '' ? 0 : (new Money($minor, $currency))->toMajor();
        $perCurrency = fn (array $rows, string $key, Closure $base) => collect($rows)->flatMap(fn (array $row) => (array) $row[$key] === []
            ? [$base($row) + ['currency' => '', 'amount' => 0]]
            : collect((array) $row[$key])->map(fn (int $amount, string $currency) => $base($row) + ['currency' => $currency, 'amount' => $money($amount, $currency)])->values()->all()
        )->values()->all();

        return match ($section) {
            'daily' => $this->daily($edition),
            'cumulative' => collect($this->cumulative($edition))->flatMap(fn (array $s) => array_map(
                fn (array $p) => ['edition' => $s['edition'], 'days_from_deadline' => $p['x'], 'paid_entries_cumulative' => $p['y']], $s['points'],
            ))->values()->all(),
            'funnel' => $this->funnel($this->snapshot($edition)),
            'countries' => $perCurrency($this->countries($edition), 'revenue', fn (array $r) => ['country' => $r['country'], 'name' => $r['name'],
                'registrations' => $r['registrations'], 'entries_created' => $r['entries_created'], 'entries_paid' => $r['entries_paid']]),
            'currencies' => array_map(fn (array $r) => [...$r, 'revenue' => $money($r['revenue'], $r['currency']), 'discount' => $money($r['discount'], $r['currency']),
                'refunded' => $money($r['refunded'], $r['currency']), 'net' => $money($r['net'], $r['currency'])], $this->totals($edition)['currencies']),
            'gateways' => array_map(fn (array $r) => [...$r, 'revenue' => $money($r['revenue'], $r['currency'])], $this->gateways($edition)),
            'coupons' => array_map(fn (array $r) => [...$r, 'discount' => $money($r['discount'], $r['currency']), 'revenue' => $money($r['revenue'], $r['currency'])], $this->coupons($edition)),
            'categories' => $perCurrency($this->categories($edition), 'fees', fn (array $r) => ['category' => $r['category'],
                'entries_created' => $r['entries_created'], 'entries_paid' => $r['entries_paid']]),
            'sources', 'campaigns' => $perCurrency($this->attribution($edition, rtrim($section, 's')), 'revenue', fn (array $r) => [
                rtrim($section, 's') => $r['value'], 'registrations' => $r['registrations'], 'orders' => $r['orders'], 'entries_paid' => $r['entries_paid']]),
            default => [],
        };
    }

    /**
     * Sums of every metric of a dimension per value and currency.
     *
     * @return Collection<int, array{value: string, currency: string, registrations: int, visitors: int, entries_created: int, entries_paid: int, orders: int, revenue: int, discount: int, refunds: int, refunded: int}>
     */
    private function grouped(Edition $edition, string $dimension): Collection
    {
        $sums = implode(', ', array_map(fn (string $m) => "sum({$m}) as {$m}", DailyEditionStat::METRICS));

        return DailyEditionStat::query()->where('edition_id', $edition->id)->where('dimension', $dimension)
            ->selectRaw("value, currency, {$sums}")->groupBy('value', 'currency')->toBase()->get()
            ->map(fn (object $row): array => [
                'value' => (string) $row->value,
                'currency' => (string) $row->currency,
                'registrations' => (int) $row->registrations,
                'visitors' => (int) $row->visitors,
                'entries_created' => (int) $row->entries_created,
                'entries_paid' => (int) $row->entries_paid,
                'orders' => (int) $row->orders,
                'revenue' => (int) $row->revenue,
                'discount' => (int) $row->discount,
                'refunds' => (int) $row->refunds,
                'refunded' => (int) $row->refunded,
            ])->values();
    }

    /**
     * One row per dimension value: counts summed over currencies, revenue kept per currency.
     *
     * @return Collection<int, array{value: string, registrations: int, visitors: int, entries_created: int, entries_paid: int, orders: int, revenue: array<string, int>}>
     */
    private function byValue(Edition $edition, string $dimension): Collection
    {
        return $this->grouped($edition, $dimension)->groupBy('value')
            ->map(fn (Collection $rows) => [
                'value' => (string) $rows->first()['value'],
                'registrations' => (int) $rows->sum('registrations'),
                'visitors' => (int) $rows->sum('visitors'),
                'entries_created' => (int) $rows->sum('entries_created'),
                'entries_paid' => (int) $rows->sum('entries_paid'),
                'orders' => (int) $rows->sum('orders'),
                'revenue' => $rows->where('currency', '!=', '')->where('revenue', '>', 0)
                    ->mapWithKeys(fn (array $r) => [(string) $r['currency'] => (int) $r['revenue']])->sortDesc()->all(),
            ])->values();
    }
}
