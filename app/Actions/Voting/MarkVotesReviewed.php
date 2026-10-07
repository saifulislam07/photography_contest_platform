<?php

namespace App\Actions\Voting;

use App\Models\PublicVote;
use App\Models\PublicVotingRound;
use App\Models\User;

/**
 * Staff looked at flagged votes and keep them (a family on one connection, a school
 * club…): they leave the review queue and go on counting. Logged.
 */
class MarkVotesReviewed
{
    /**
     * @param  list<int>  $voteIds
     */
    public function handle(PublicVotingRound $round, array $voteIds, User $actor): int
    {
        $count = PublicVote::query()->where('round_id', $round->id)->whereIn('id', $voteIds)->awaitingReview()
            ->update(['reviewed_at' => now(), 'reviewed_by' => $actor->id, 'updated_at' => now()]);

        if ($count > 0) {
            activity('voting')->causedBy($actor)->performedOn($round)->event('votes_reviewed')
                ->withProperties(['count' => $count, 'votes' => array_slice($voteIds, 0, 500)])
                ->log("{$count} flagged votes kept after review");
        }

        return $count;
    }
}
