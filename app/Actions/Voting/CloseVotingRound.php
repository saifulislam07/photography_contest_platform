<?php

namespace App\Actions\Voting;

use App\Enums\VotingStatus;
use App\Models\PublicVotingRound;
use App\Models\User;
use App\Services\Gallery\GalleryCache;
use App\Services\Voting\VoteScanner;
use App\Services\Voting\VotingGallery;
use Illuminate\Validation\ValidationException;

/**
 * Ends a People's Choice round — by staff, or by voting:sync once closes_at passes
 * (actor null). Unconfirmed votes can no longer be confirmed; a last scan flags
 * clusters before staff review the votes and award the prize.
 */
class CloseVotingRound
{
    public function __construct(
        private readonly VoteScanner $scanner,
        private readonly GalleryCache $cache,
    ) {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(PublicVotingRound $round, ?User $actor): PublicVotingRound
    {
        if ($round->status !== VotingStatus::Open) {
            throw ValidationException::withMessages(['close' => __('Only an open vote can be closed.')]);
        }

        $round->forceFill([
            'status' => VotingStatus::Closed,
            'closed_at' => now(),
            // Closed early by staff: the public pages show the real end.
            'closes_at' => $round->closes_at !== null && $round->closes_at->isFuture() ? now() : $round->closes_at,
        ])->save();

        activity('voting')->causedBy($actor)->performedOn($round)->event('voting_closed')
            ->withProperties(['scheduled' => $actor === null])
            ->log("Closed {$round->title()}");

        $this->scanner->scan($round);
        $this->cache->flush();
        VotingGallery::forgetNav();

        return $round;
    }
}
