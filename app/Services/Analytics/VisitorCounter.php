<?php

namespace App\Services\Analytics;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Unique visitors per day, without cookies of its own and without storing who visited:
 * each session is remembered for two days as a hashed cache key (one per day), and only
 * the day's count is kept. `flush()` (nightly, before stats:build) copies the counts of
 * recent days into daily_visitors. Crawlers are not counted.
 */
class VisitorCounter
{
    private const BOTS = '/bot|crawl|spider|slurp|preview|monitor|uptime|curl|wget|python|httpclient|headless|lighthouse|k6\//i';

    public function record(Request $request): void
    {
        if (! $request->hasSession() || preg_match(self::BOTS, (string) $request->userAgent()) === 1 || $request->userAgent() === null) {
            return;
        }

        $date = CarbonImmutable::now()->toDateString();
        $visitor = hash_hmac('sha256', $request->session()->getId().'|'.$date, (string) config('app.key'));

        if (Cache::add("visitors:{$date}:".substr($visitor, 0, 32), 1, now()->addDays(2))) {
            Cache::add("visitors:{$date}", 0, now()->addDays(3));
            Cache::increment("visitors:{$date}");
        }
    }

    public function count(string $date): int
    {
        return (int) Cache::get("visitors:{$date}", 0);
    }

    /**
     * Copies the counts of the last few days (today included) into daily_visitors.
     */
    public function flush(int $days = 3): int
    {
        $written = 0;

        for ($i = 0; $i < $days; $i++) {
            $date = CarbonImmutable::now()->subDays($i)->toDateString();
            $count = $this->count($date);

            if ($count > 0) {
                $existing = (int) DB::table('daily_visitors')->where('date', $date)->value('visitors');
                DB::table('daily_visitors')->updateOrInsert(['date' => $date], ['visitors' => max($existing, $count)]);
                $written++;
            }
        }

        return $written;
    }
}
