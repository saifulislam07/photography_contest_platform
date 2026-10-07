<?php

namespace App\Services\Voting;

use App\Actions\Results\ComputeResults;
use App\Enums\EntryStatus;
use App\Enums\ResultStage;
use App\Models\Entry;
use App\Models\PublicVotingRound;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Which entries can be in a People's Choice pool: for the stage pools every submitted
 * entry whose result reached the shortlist / the final; for a hand-picked pool the
 * judged entries staff choose from (anything past screening).
 */
class PoolCandidates
{
    public function __construct(private readonly ComputeResults $compute)
    {
        //
    }

    /**
     * The entries a stage pool takes (results recomputed first, so they are current).
     *
     * @return Collection<int, Entry>
     */
    public function forPool(PublicVotingRound $round): Collection
    {
        $minimum = $round->pool->minimumStage() ?? ResultStage::Longlisted;
        $this->compute->handle($round->edition);

        return $this->query($round, $minimum)->get();
    }

    /**
     * What staff can pick from for a hand-picked pool.
     *
     * @return Collection<int, Entry>
     */
    public function forManualSelection(PublicVotingRound $round): Collection
    {
        return $this->query($round, ResultStage::Longlisted)
            ->with(['user:id,name', 'result', 'images' => fn ($q) => $q->with('upload')->limit(1)])
            ->get();
    }

    /**
     * @return Builder<Entry>
     */
    private function query(PublicVotingRound $round, ResultStage $minimum): Builder
    {
        $stages = array_map(fn (ResultStage $s) => $s->value, array_filter(ResultStage::cases(), fn (ResultStage $s) => $s->atLeast($minimum)));

        return Entry::query()->where('edition_id', $round->edition_id)->where('status', EntryStatus::Submitted)
            ->whereHas('result', fn (Builder $q) => $q->whereIn('stage', $stages))
            ->with('category')->orderBy('category_id')->orderBy('code');
    }
}
