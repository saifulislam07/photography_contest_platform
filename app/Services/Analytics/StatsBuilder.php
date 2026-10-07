<?php

namespace App\Services\Analytics;

use App\Enums\EntryStatus;
use App\Enums\PaymentStatus;
use App\Enums\RefundStatus;
use App\Enums\Role;
use App\Models\DailyEditionStat;
use App\Models\Edition;
use App\Models\EditionStat;
use App\Models\User;
use App\Services\Reports\FinanceReport;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Builds an edition's aggregate tables from the raw ones (Phase 23, `stats:build`):
 *
 * - daily_edition_stats — per local day and dimension (total, country, category, coupon,
 *   gateway, source, campaign): registrations and visitors during the season, entries
 *   created, and for orders paid that day (per currency) orders, paid entries, revenue
 *   (order totals; per category the entry fees before discounts), discounts, and
 *   refunds processed that day;
 * - edition_stats — the registration funnel of the season's new accounts, entrants,
 *   paying and returning users, paid and submitted entries, countries, visitors.
 *
 * Days are rebuilt from scratch (delete + insert in one transaction), so running it
 * again is always safe. Unknown values: country "??", source "(unknown)", campaign "(none)".
 */
class StatsBuilder
{
    public const UNKNOWN_COUNTRY = '??';

    public const UNKNOWN_SOURCE = '(unknown)';

    public const NO_CAMPAIGN = '(none)';

    /** @var array<string, array<string, mixed>> */
    private array $rows = [];

    public function __construct(private readonly EditionSeason $season)
    {
        //
    }

    /**
     * Rebuilds the days from $fromDate (the edition's local date; null = everything) and the snapshot.
     *
     * @return int daily rows written
     */
    public function build(Edition $edition, ?string $fromDate = null): int
    {
        $this->rows = [];
        $offset = $this->season->offsetSeconds($edition);
        $day = fn (string $column) => "DATE(DATE_ADD({$column}, INTERVAL {$offset} SECOND))";
        $since = $fromDate !== null ? CarbonImmutable::parse($fromDate)->subSeconds($offset) : null; // local midnight in UTC
        $seasonFrom = $this->season->startsAt($edition);
        $seasonTo = $this->season->endsAt($edition);

        $this->entriesCreated($edition, $day, $since);
        $this->paidOrders($edition, $day, $since);
        $this->categoryFees($edition, $day, $since);
        $this->refunds($edition, $day, $since);
        $this->registrations($day, $since, $seasonFrom, $seasonTo);
        $this->visitors($edition, $fromDate, $seasonFrom, $seasonTo);

        DB::transaction(function () use ($edition, $fromDate) {
            DailyEditionStat::query()->where('edition_id', $edition->id)
                ->when($fromDate !== null, fn ($q) => $q->where('date', '>=', $fromDate))
                ->delete();

            $rows = array_map(fn (array $row) => ['edition_id' => $edition->id, ...$row], array_values($this->rows));

            foreach (array_chunk($rows, 500) as $chunk) {
                DailyEditionStat::query()->insert($chunk);
            }
        });

        $this->snapshot($edition, $seasonFrom, $seasonTo);

        return count($this->rows);
    }

    /**
     * @param  Closure(string): string  $day
     */
    private function entriesCreated(Edition $edition, Closure $day, ?CarbonImmutable $since): void
    {
        $rows = DB::table('entries')->join('users', 'users.id', '=', 'entries.user_id')
            ->where('entries.edition_id', $edition->id)
            ->when($since, fn (Builder $q) => $q->where('entries.created_at', '>=', $since))
            ->selectRaw("{$day('entries.created_at')} as d, {$this->country()} as country, entries.category_id, count(*) as n")
            ->groupBy('d', 'country', 'entries.category_id')->get();

        foreach ($rows as $row) {
            $metrics = ['entries_created' => (int) $row->n];
            $this->add('total', '', '', $row->d, $metrics);
            $this->add('country', $row->country, '', $row->d, $metrics);
            $this->add('category', (string) $row->category_id, '', $row->d, $metrics);
        }
    }

    /**
     * @param  Closure(string): string  $day
     */
    private function paidOrders(Edition $edition, Closure $day, ?CarbonImmutable $since): void
    {
        $items = DB::table('order_items')->selectRaw('order_id, count(*) as n')->groupBy('order_id');
        $gateways = DB::table('payments')->where('status', PaymentStatus::Succeeded->value)
            ->selectRaw('order_id, max(gateway) as gateway')->groupBy('order_id');

        $rows = $this->paid($edition, $since)
            ->join('users', 'users.id', '=', 'orders.user_id')
            ->leftJoin('coupons', 'coupons.id', '=', 'orders.coupon_id')
            ->leftJoin('user_attributions as ua', 'ua.user_id', '=', 'orders.user_id')
            ->leftJoinSub($items, 'oi', 'oi.order_id', '=', 'orders.id')
            ->leftJoinSub($gateways, 'pg', 'pg.order_id', '=', 'orders.id')
            ->selectRaw(implode(', ', [
                "{$day('orders.paid_at')} as d",
                'orders.currency',
                "{$this->country()} as country",
                'coupons.code as coupon',
                "COALESCE(pg.gateway, 'free') as gateway",
                "COALESCE(ua.source, '".self::UNKNOWN_SOURCE."') as source",
                "COALESCE(ua.campaign, '".self::NO_CAMPAIGN."') as campaign",
                'count(*) as orders',
                'sum(COALESCE(oi.n, 0)) as entries',
                'sum(orders.total) as revenue',
                'sum(orders.discount) as discount',
            ]))
            ->groupBy('d', 'orders.currency', 'country', 'coupon', 'gateway', 'source', 'campaign')->get();

        foreach ($rows as $row) {
            $metrics = ['orders' => (int) $row->orders, 'entries_paid' => (int) $row->entries, 'revenue' => (int) $row->revenue, 'discount' => (int) $row->discount];
            $this->add('total', '', $row->currency, $row->d, $metrics);
            $this->add('country', $row->country, $row->currency, $row->d, $metrics);
            $this->add('gateway', $row->gateway, $row->currency, $row->d, $metrics);
            $this->add('source', $row->source, $row->currency, $row->d, $metrics);
            $this->add('campaign', $row->campaign, $row->currency, $row->d, $metrics);

            if ($row->coupon !== null) {
                $this->add('coupon', $row->coupon, $row->currency, $row->d, $metrics);
            }
        }
    }

    /**
     * Entry fees per category (before order-level discounts, which are not per entry).
     *
     * @param  Closure(string): string  $day
     */
    private function categoryFees(Edition $edition, Closure $day, ?CarbonImmutable $since): void
    {
        $rows = $this->paid($edition, $since)
            ->join('order_items', 'order_items.order_id', '=', 'orders.id')
            ->join('entries', 'entries.id', '=', 'order_items.entry_id')
            ->selectRaw("{$day('orders.paid_at')} as d, orders.currency, entries.category_id, count(*) as n, sum(order_items.amount) as fees")
            ->groupBy('d', 'orders.currency', 'entries.category_id')->get();

        foreach ($rows as $row) {
            $this->add('category', (string) $row->category_id, $row->currency, $row->d, ['entries_paid' => (int) $row->n, 'revenue' => (int) $row->fees]);
        }
    }

    /**
     * @param  Closure(string): string  $day
     */
    private function refunds(Edition $edition, Closure $day, ?CarbonImmutable $since): void
    {
        $rows = DB::table('refunds')->join('orders', 'orders.id', '=', 'refunds.order_id')
            ->where('orders.edition_id', $edition->id)
            ->where('refunds.status', RefundStatus::Succeeded->value)->whereNotNull('refunds.processed_at')
            ->when($since, fn (Builder $q) => $q->where('refunds.processed_at', '>=', $since))
            ->selectRaw("{$day('refunds.processed_at')} as d, refunds.currency, count(*) as n, sum(refunds.amount) as amount")
            ->groupBy('d', 'refunds.currency')->get();

        foreach ($rows as $row) {
            $this->add('total', '', $row->currency, $row->d, ['refunds' => (int) $row->n, 'refunded' => (int) $row->amount]);
        }
    }

    /**
     * New accounts during the season (staff and sponsor viewers left out).
     *
     * @param  Closure(string): string  $day
     */
    private function registrations(Closure $day, ?CarbonImmutable $since, CarbonImmutable $seasonFrom, CarbonImmutable $seasonTo): void
    {
        $from = $since !== null && $since->greaterThan($seasonFrom) ? $since : $seasonFrom;

        $rows = $this->entrantAccounts()
            ->leftJoin('user_attributions as ua', 'ua.user_id', '=', 'users.id')
            ->whereBetween('users.created_at', [$from, $seasonTo])
            ->selectRaw(implode(', ', [
                "{$day('users.created_at')} as d",
                "{$this->country()} as country",
                "COALESCE(ua.source, '".self::UNKNOWN_SOURCE."') as source",
                "COALESCE(ua.campaign, '".self::NO_CAMPAIGN."') as campaign",
                'count(*) as n',
            ]))
            ->groupBy('d', 'country', 'source', 'campaign')->get();

        foreach ($rows as $row) {
            $metrics = ['registrations' => (int) $row->n];
            $this->add('total', '', '', $row->d, $metrics);
            $this->add('country', $row->country, '', $row->d, $metrics);
            $this->add('source', $row->source, '', $row->d, $metrics);
            $this->add('campaign', $row->campaign, '', $row->d, $metrics);
        }
    }

    private function visitors(Edition $edition, ?string $fromDate, CarbonImmutable $seasonFrom, CarbonImmutable $seasonTo): void
    {
        $first = $this->season->localDate($edition, $seasonFrom);
        $from = $fromDate !== null && $fromDate > $first ? $fromDate : $first;

        $rows = DB::table('daily_visitors')->whereBetween('date', [$from, $this->season->localDate($edition, $seasonTo)])->get();

        foreach ($rows as $row) {
            $this->add('total', '', '', (string) $row->date, ['visitors' => (int) $row->visitors]);
        }
    }

    private function snapshot(Edition $edition, CarbonImmutable $seasonFrom, CarbonImmutable $seasonTo): void
    {
        $paidUsers = fn (Builder $q) => $q->from('orders')->whereColumn('orders.user_id', 'users.id')->where('orders.edition_id', $edition->id)
            ->whereIn('orders.status', $this->paidStatuses());
        $cohort = fn () => $this->entrantAccounts()->whereBetween('users.created_at', [$seasonFrom, $seasonTo]);

        $paying = $this->paid($edition, null)->distinct()->pluck('orders.user_id');
        $earlier = Edition::query()->where('year', '<', $edition->year)->pluck('id');
        $returning = $earlier->isEmpty() ? 0 : DB::table('orders')->whereIn('edition_id', $earlier)
            ->whereIn('status', $this->paidStatuses())->whereIn('user_id', $paying)->distinct()->count('user_id');
        $submitted = DB::table('entries')->where('entries.edition_id', $edition->id)->where('entries.status', EntryStatus::Submitted->value);
        $deadline = $this->season->deadline($edition);

        EditionStat::query()->updateOrCreate(['edition_id' => $edition->id], [
            'season_starts_on' => $this->season->localDate($edition, $seasonFrom),
            'deadline_on' => $deadline ? $this->season->localDate($edition, $deadline) : null,
            'funnel_registered' => $cohort()->count(),
            'funnel_verified' => $cohort()->whereNotNull('users.email_verified_at')->count(),
            'funnel_drafted' => $cohort()->whereExists(fn (Builder $q) => $q->from('entries')->whereColumn('entries.user_id', 'users.id')->where('entries.edition_id', $edition->id))->count(),
            'funnel_carted' => $cohort()->where(fn (Builder $q) => $q
                ->whereExists(fn (Builder $q) => $q->from('carts')->join('cart_items', 'cart_items.cart_id', '=', 'carts.id')
                    ->whereColumn('carts.user_id', 'users.id')->where('carts.edition_id', $edition->id))
                ->orWhereExists(fn (Builder $q) => $q->from('orders')->whereColumn('orders.user_id', 'users.id')->where('orders.edition_id', $edition->id)))->count(),
            'funnel_paid' => $cohort()->whereExists($paidUsers)->count(),
            'entrants' => (clone $submitted)->distinct()->count('entries.user_id'),
            'paying_users' => $paying->count(),
            'returning_users' => $returning,
            'entries_paid' => $this->paid($edition, null)->join('order_items', 'order_items.order_id', '=', 'orders.id')->count(),
            'entries_submitted' => (clone $submitted)->count(),
            'countries' => (clone $submitted)->join('users', 'users.id', '=', 'entries.user_id')
                ->whereNotNull('users.country')->where('users.country', '!=', '')->distinct()->count('users.country'),
            'visitors' => (int) DB::table('daily_visitors')
                ->whereBetween('date', [$this->season->localDate($edition, $seasonFrom), $this->season->localDate($edition, $seasonTo)])->sum('visitors'),
            'computed_at' => now(),
        ]);
    }

    /**
     * Orders of the edition that took money, paid since $since.
     */
    private function paid(Edition $edition, ?CarbonImmutable $since): Builder
    {
        return DB::table('orders')->where('orders.edition_id', $edition->id)
            ->whereIn('orders.status', $this->paidStatuses())->whereNotNull('orders.paid_at')
            ->when($since, fn (Builder $q) => $q->where('orders.paid_at', '>=', $since));
    }

    /**
     * Accounts that can enter: everyone but staff and sponsor viewers.
     */
    private function entrantAccounts(): Builder
    {
        $excluded = Role::values([...Role::staff(), Role::SponsorViewer]);

        return DB::table('users')->whereNotExists(fn (Builder $q) => $q->from('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereColumn('model_has_roles.model_id', 'users.id')
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->whereIn('roles.name', $excluded));
    }

    /**
     * @return list<string>
     */
    private function paidStatuses(): array
    {
        return array_map(fn ($status) => $status->value, FinanceReport::PAID_STATUSES);
    }

    private function country(): string
    {
        return "COALESCE(NULLIF(users.country, ''), '".self::UNKNOWN_COUNTRY."')";
    }

    /**
     * @param  array<string, int>  $metrics
     */
    private function add(string $dimension, string $value, string $currency, string $date, array $metrics): void
    {
        $key = "{$dimension}|{$value}|{$currency}|{$date}";
        $this->rows[$key] ??= ['dimension' => $dimension, 'value' => mb_substr($value, 0, 100), 'currency' => $currency, 'date' => $date]
            + array_fill_keys(DailyEditionStat::METRICS, 0);

        foreach ($metrics as $metric => $count) {
            $this->rows[$key][$metric] += $count;
        }
    }
}
