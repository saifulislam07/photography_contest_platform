<?php

namespace App\Console\Commands;

use App\Enums\EditionPhase;
use App\Models\Edition;
use App\Models\EditionStat;
use App\Services\Analytics\StatsBuilder;
use App\Services\Analytics\VisitorCounter;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Nightly (Phase 23): moves the visitor counts into daily_visitors, then rebuilds the
 * analytics aggregates of every edition that is not archived — the last few days by
 * default (late payments and refunds land on earlier days), everything with --full.
 */
class BuildStats extends Command
{
    protected $signature = 'stats:build
        {--edition=* : Only these edition ids}
        {--days=3 : Rebuild this many recent days}
        {--full : Rebuild every day of each edition}';

    protected $description = 'Build the analytics aggregate tables (daily_edition_stats, edition_stats)';

    public function handle(StatsBuilder $builder, VisitorCounter $visitors): int
    {
        $visitors->flush(max(1, (int) $this->option('days')));

        $editions = Edition::query()
            ->when($this->option('edition'), fn ($q, $ids) => $q->whereIn('id', (array) $ids))
            ->when(! $this->option('edition') && ! $this->option('full'), fn ($q) => $q->where('current_phase', '!=', EditionPhase::Archived->value))
            ->orderBy('year')->get();

        foreach ($editions as $edition) {
            // An edition built for the first time gets every day.
            $full = $this->option('full') || ! EditionStat::query()->where('edition_id', $edition->id)->exists();
            $from = $full ? null : CarbonImmutable::now($edition->timezone)->subDays(max(1, (int) $this->option('days')) - 1)->toDateString();
            $rows = $builder->build($edition, $from);
            $this->line("{$edition->name}: {$rows} daily rows".($from ? " since {$from}" : ' (full rebuild)'));
        }

        return self::SUCCESS;
    }
}
