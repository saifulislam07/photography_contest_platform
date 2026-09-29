<?php

namespace App\Services\Sponsors;

use App\Enums\SponsorPlacement;
use Carbon\CarbonImmutable;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

/**
 * Counts sponsor impressions and clicks per day and placement — numbers only,
 * nothing about the visitor. With the "redis" driver each count is one HINCRBY
 * on a hash per day; `flush()` (daily command) adds finished days to
 * sponsor_stats. The "database" driver writes straight to sponsor_stats.
 */
class SponsorCounter
{
    public const IMPRESSIONS = 'impressions';

    public const CLICKS = 'clicks';

    private const DAYS_KEY = 'sponsor-stats:days';

    public function record(int $sponsorId, int $editionId, SponsorPlacement $placement, string $metric, int $count = 1): void
    {
        $date = now()->toDateString();

        if (config('sponsors.counter') === 'database') {
            $this->add([[$sponsorId, $editionId, $date, $placement->value, $metric, $count]]);

            return;
        }

        $redis = $this->redis();
        $redis->hincrby("sponsor-stats:{$date}", "{$sponsorId}:{$editionId}:{$placement->value}:{$metric}", $count);
        $redis->sadd(self::DAYS_KEY, [$date]);
    }

    /**
     * Moves counted days into sponsor_stats (today too when $includeToday).
     * Each day's hash is renamed first, so counts arriving meanwhile are kept.
     *
     * @return int rows added or updated
     */
    public function flush(bool $includeToday = false): int
    {
        if (config('sponsors.counter') === 'database') {
            return 0;
        }

        $redis = $this->redis();
        $today = CarbonImmutable::now()->toDateString();
        $rows = 0;

        foreach ((array) $redis->smembers(self::DAYS_KEY) as $date) {
            $date = (string) $date;

            if ($date > $today || ($date === $today && ! $includeToday)) {
                continue;
            }

            $key = "sponsor-stats:{$date}";
            $work = "{$key}:flushing:".Str::random(8);

            if ($redis->exists($key)) {
                $redis->rename($key, $work);
                $counts = [];

                foreach ((array) $redis->hgetall($work) as $field => $value) {
                    $parts = explode(':', (string) $field);

                    if (count($parts) === 4 && SponsorPlacement::tryFrom($parts[2]) !== null) {
                        $counts[] = [(int) $parts[0], (int) $parts[1], $date, $parts[2], $parts[3], (int) $value];
                    }
                }

                $rows += $this->add($counts);
                $redis->del($work);
            }

            if ($date < $today) {
                $redis->srem(self::DAYS_KEY, $date);
            }
        }

        return $rows;
    }

    /**
     * @param  list<array{0: int, 1: int, 2: string, 3: string, 4: string, 5: int}>  $counts  sponsor, edition, date, placement, metric, count
     */
    private function add(array $counts): int
    {
        $rows = [];

        foreach ($counts as [$sponsor, $edition, $date, $placement, $metric, $count]) {
            $key = "{$sponsor}:{$edition}:{$date}:{$placement}";
            $rows[$key] ??= ['sponsor_id' => $sponsor, 'edition_id' => $edition, 'date' => $date, 'placement' => $placement, 'impressions' => 0, 'clicks' => 0, 'created_at' => now(), 'updated_at' => now()];
            $rows[$key][$metric === self::CLICKS ? 'clicks' : 'impressions'] += $count;
        }

        if ($rows === []) {
            return 0;
        }

        // Sponsors or editions deleted meanwhile are skipped.
        $valid = array_filter($rows, fn (array $row) => DB::table('sponsors')->where('id', $row['sponsor_id'])->exists()
            && DB::table('editions')->where('id', $row['edition_id'])->exists());

        DB::table('sponsor_stats')->upsert(array_values($valid), ['sponsor_id', 'edition_id', 'date', 'placement'], [
            'impressions' => DB::raw('impressions + VALUES(impressions)'),
            'clicks' => DB::raw('clicks + VALUES(clicks)'),
            'updated_at' => DB::raw('VALUES(updated_at)'),
        ]);

        return count($valid);
    }

    private function redis(): Connection
    {
        return Redis::connection((string) config('sponsors.redis_connection', 'default'));
    }
}
