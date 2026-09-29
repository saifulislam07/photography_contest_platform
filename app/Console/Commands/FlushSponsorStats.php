<?php

namespace App\Console\Commands;

use App\Services\Sponsors\SponsorCounter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Daily: moves the sponsor counts gathered in Redis into sponsor_stats.
 */
#[Signature('sponsors:flush-stats {--today : Also flush today\'s counts so far}')]
#[Description('Move sponsor impression and click counts from Redis to the database (scheduled daily)')]
class FlushSponsorStats extends Command
{
    public function handle(SponsorCounter $counter): int
    {
        $rows = $counter->flush((bool) $this->option('today'));

        $this->info("Sponsor stats flushed: {$rows} rows.");

        return self::SUCCESS;
    }
}
