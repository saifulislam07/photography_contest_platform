<?php

namespace App\Actions\Voting;

use App\Enums\VotingPool;
use App\Models\Entry;
use App\Models\PublicVotingEntry;
use App\Models\PublicVotingRound;
use App\Models\User;
use App\Services\Voting\PoolCandidates;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Staff pick the entries of a hand-picked pool (draft rounds only), from the judged
 * entries of the edition (PoolCandidates::forManualSelection).
 */
class SavePoolSelection
{
    public function __construct(private readonly PoolCandidates $candidates)
    {
        //
    }

    /**
     * @param  list<int>  $entryIds
     *
     * @throws ValidationException
     */
    public function handle(PublicVotingRound $round, array $entryIds, User $actor): int
    {
        if ($round->pool !== VotingPool::Manual || ! $round->isEditable()) {
            throw ValidationException::withMessages(['entries' => __('Only a hand-picked pool can be changed, and only before the vote opens.')]);
        }

        $allowed = $this->candidates->forManualSelection($round)->keyBy('id');
        $picked = collect($entryIds)->map(fn ($id) => (int) $id)->unique()->filter(fn (int $id) => $allowed->has($id))->values();

        DB::transaction(function () use ($round, $picked, $allowed) {
            PublicVotingEntry::query()->where('round_id', $round->id)->whereNotIn('entry_id', $picked)->delete();

            $picked->each(function (int $id) use ($round, $allowed) {
                /** @var Entry $entry */
                $entry = $allowed[$id];
                PublicVotingEntry::query()->firstOrCreate(['round_id' => $round->id, 'entry_id' => $id], ['category_id' => $entry->category_id]);
            });
        });

        activity('voting')->causedBy($actor)->performedOn($round)->event('pool_changed')
            ->withProperties(['entries' => $picked->count()])
            ->log("Pool of {$round->title()}: {$picked->count()} entries");

        return $picked->count();
    }
}
