<?php

namespace App\Services\Sponsors;

use App\Enums\SponsorPlacement;
use App\Models\Edition;
use App\Models\EditionSponsor;
use App\Models\EditionStat;
use App\Models\Sponsor;
use App\Models\SponsorStat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A sponsor's exposure in one edition: totals, per placement, per month and the
 * last 30 days. Shown to staff, to the sponsor's own viewers and as a PDF.
 */
class SponsorReport
{
    /**
     * Editions the sponsor has data or an assignment in, newest first.
     *
     * @return Collection<int, Edition>
     */
    public function editions(Sponsor $sponsor): Collection
    {
        $ids = EditionSponsor::query()->where('sponsor_id', $sponsor->id)->pluck('edition_id')
            ->merge(SponsorStat::query()->where('sponsor_id', $sponsor->id)->distinct()->pluck('edition_id'))
            ->unique();

        return Edition::query()->whereIn('id', $ids)->orderByDesc('year')->get();
    }

    /**
     * @return array{sponsor: Sponsor, edition: Edition, tier: string|null, placements: list<string>, totals: array{impressions: int, clicks: int, ctr: float|null}, byPlacement: list<array{placement: string, label: string, impressions: int, clicks: int, ctr: float|null}>, byMonth: list<array{month: string, impressions: int, clicks: int}>, daily: list<array{date: string, impressions: int, clicks: int}>, peak: int, updated: string|null, context: array{visitors: int, entries: int, countries: int}|null}
     */
    public function build(Sponsor $sponsor, Edition $edition): array
    {
        $stats = SponsorStat::query()->where('sponsor_id', $sponsor->id)->where('edition_id', $edition->id)->orderBy('date')->get();
        $assignment = EditionSponsor::query()->where('sponsor_id', $sponsor->id)->where('edition_id', $edition->id)->with('tier')->first();

        $totals = $this->sum($stats);

        $byPlacement = $stats->groupBy('placement')->map(fn (Collection $rows, string $placement) => [
            'placement' => $placement,
            'label' => SponsorPlacement::tryFrom($placement)?->label() ?? $placement,
            ...$this->sum($rows),
        ])->sortByDesc('impressions')->values()->all();

        $byMonth = $stats->groupBy(fn (SponsorStat $s) => $s->date->format('Y-m'))->map(fn (Collection $rows, string $month) => [
            'month' => CarbonImmutable::createFromFormat('Y-m', $month)?->format('F Y') ?? $month,
            'impressions' => (int) $rows->sum('impressions'),
            'clicks' => (int) $rows->sum('clicks'),
        ])->values()->all();

        $end = CarbonImmutable::now()->startOfDay();
        $byDate = $stats->groupBy(fn (SponsorStat $s) => $s->date->toDateString());
        $daily = [];
        for ($day = $end->subDays(29); $day <= $end; $day = $day->addDay()) {
            $rows = $byDate->get($day->toDateString(), collect());
            $daily[] = ['date' => $day->toDateString(), 'impressions' => (int) $rows->sum('impressions'), 'clicks' => (int) $rows->sum('clicks')];
        }

        return [
            'sponsor' => $sponsor,
            'edition' => $edition,
            'tier' => $assignment?->tier?->name,
            'placements' => $assignment->placements ?? [],
            'totals' => $totals,
            'byPlacement' => $byPlacement,
            'byMonth' => $byMonth,
            'daily' => $daily,
            'peak' => max(1, ...array_column($daily, 'impressions')),
            'updated' => $stats->max('updated_at')?->toIso8601ZuluString(),
            'context' => $this->context($edition),
        ];
    }

    /**
     * The edition around the sponsorship (Phase 23 aggregates): visitors during the
     * season, submitted entries and the countries they came from.
     *
     * @return array{visitors: int, entries: int, countries: int}|null
     */
    private function context(Edition $edition): ?array
    {
        $stat = EditionStat::query()->where('edition_id', $edition->id)->first();

        return $stat ? ['visitors' => $stat->visitors, 'entries' => $stat->entries_submitted, 'countries' => $stat->countries] : null;
    }

    /**
     * @param  Collection<int, SponsorStat>  $rows
     * @return array{impressions: int, clicks: int, ctr: float|null}
     */
    private function sum(Collection $rows): array
    {
        $impressions = (int) $rows->sum('impressions');
        $clicks = (int) $rows->sum('clicks');

        return ['impressions' => $impressions, 'clicks' => $clicks, 'ctr' => $impressions > 0 ? round($clicks / $impressions * 100, 2) : null];
    }
}
