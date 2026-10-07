<?php

namespace App\Actions\Voting;

use App\Models\PublicVote;
use App\Models\PublicVotingRound;
use App\Models\User;
use App\Services\Voting\VoteTally;
use Illuminate\Validation\ValidationException;

/**
 * Staff void votes of a round (usually flagged ones) with a reason: they stop counting
 * at once and the result is recounted. Voided votes keep their slot, so the voter
 * cannot simply vote again. Logged with the reason and the votes affected.
 */
class VoidVotes
{
    public function __construct(private readonly VoteTally $tally)
    {
        //
    }

    /**
     * @param  list<int>  $voteIds
     *
     * @throws ValidationException
     */
    public function handle(PublicVotingRound $round, array $voteIds, string $reason, User $actor): int
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Give a reason for voiding these votes.')]);
        }

        $votes = PublicVote::query()->where('round_id', $round->id)->whereIn('id', $voteIds)
            ->whereNotNull('confirmed_at')->whereNull('voided_at')->get(['id', 'entry_id', 'flags']);

        if ($votes->isEmpty()) {
            return 0;
        }

        PublicVote::query()->whereIn('id', $votes->pluck('id'))->update([
            'voided_at' => now(),
            'voided_by' => $actor->id,
            'void_reason' => mb_substr($reason, 0, 500),
            'updated_at' => now(),
        ]);

        $entries = $votes->pluck('entry_id')->unique()->map(fn ($id) => (int) $id)->values()->all();
        $this->tally->recount($round, $entries);

        activity('voting')->causedBy($actor)->performedOn($round)->event('votes_voided')
            ->withProperties([
                'count' => $votes->count(),
                'reason' => $reason,
                'votes' => $votes->pluck('id')->take(500)->all(),
                'entries' => $entries,
                'flags' => $votes->pluck('flags')->flatten()->filter()->countBy()->all(),
            ])
            ->log("{$votes->count()} votes voided: {$reason}");

        return $votes->count();
    }
}
