<?php

namespace App\Actions\Voting;

use App\Models\PublicVote;
use App\Models\PublicVotingRound;
use App\Models\User;
use App\Services\Voting\VoteTally;
use Illuminate\Validation\ValidationException;

/**
 * Undoes a void (staff voided by mistake): the votes count again and the result is
 * recounted. Needs a reason too; logged like the void.
 */
class RestoreVotes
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
            throw ValidationException::withMessages(['reason' => __('Give a reason for restoring these votes.')]);
        }

        $votes = PublicVote::query()->where('round_id', $round->id)->whereIn('id', $voteIds)->whereNotNull('voided_at')->get(['id', 'entry_id']);

        if ($votes->isEmpty()) {
            return 0;
        }

        PublicVote::query()->whereIn('id', $votes->pluck('id'))->update([
            'voided_at' => null,
            'voided_by' => null,
            'void_reason' => null,
            'reviewed_at' => now(),
            'reviewed_by' => $actor->id,
            'updated_at' => now(),
        ]);

        $entries = $votes->pluck('entry_id')->unique()->map(fn ($id) => (int) $id)->values()->all();
        $this->tally->recount($round, $entries);

        activity('voting')->causedBy($actor)->performedOn($round)->event('votes_restored')
            ->withProperties(['count' => $votes->count(), 'reason' => $reason, 'votes' => $votes->pluck('id')->take(500)->all(), 'entries' => $entries])
            ->log("{$votes->count()} votes restored: {$reason}");

        return $votes->count();
    }
}
