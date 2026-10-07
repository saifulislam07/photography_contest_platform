<?php

namespace App\Jobs;

use App\Models\PublicVotingRound;
use App\Services\Voting\VoteScanner;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Re-flags a round's suspicious votes after confirmations. Unique per round for a minute,
 * so a busy vote runs one scan at a time instead of one per confirmation.
 */
class ScanVotes implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 60;

    public function __construct(public readonly PublicVotingRound $round)
    {
        //
    }

    public function uniqueId(): string
    {
        return (string) $this->round->id;
    }

    public function handle(VoteScanner $scanner): void
    {
        $scanner->scan($this->round);
    }
}
