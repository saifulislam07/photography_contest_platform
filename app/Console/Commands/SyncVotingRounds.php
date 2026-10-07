<?php

namespace App\Console\Commands;

use App\Actions\Voting\CloseVotingRound;
use App\Enums\VotingStatus;
use App\Jobs\NotifyVotingEntrants;
use App\Jobs\ScanVotes;
use App\Models\PublicVotingRound;
use App\Services\Voting\VotingGallery;
use Illuminate\Console\Command;

/**
 * Keeps People's Choice rounds on schedule (every minute): closes rounds whose closing
 * date passed, emails the pool photographers of rounds that just started, and rescans
 * open rounds for suspicious clusters every ten minutes.
 */
class SyncVotingRounds extends Command
{
    protected $signature = 'voting:sync';

    protected $description = 'Close finished public votes, notify entrants of started ones, rescan open ones';

    public function handle(CloseVotingRound $close): int
    {
        $open = PublicVotingRound::query()->where('status', VotingStatus::Open)->with('edition')->get();

        foreach ($open as $round) {
            if ($round->closes_at !== null && ! $round->closes_at->isFuture()) {
                $close->handle($round, null);
                $this->info("Closed {$round->title()}");

                continue;
            }

            if ($round->isPublic() && $round->entrants_notified_at === null) {
                NotifyVotingEntrants::dispatch($round);
                VotingGallery::forgetNav(); // it just became visible
                $this->info("Notifying the pool of {$round->title()}");
            }

            if ($round->isPublic() && ($round->scanned_at === null || $round->scanned_at->lt(now()->subMinutes(10)))) {
                ScanVotes::dispatch($round);
            }
        }

        return self::SUCCESS;
    }
}
