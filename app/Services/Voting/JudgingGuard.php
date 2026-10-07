<?php

namespace App\Services\Voting;

use App\Enums\RoundStatus;
use App\Enums\VotingPool;
use App\Models\JudgingRound;
use App\Models\PublicVotingRound;
use Illuminate\Support\Collection;

/**
 * Protects blind judging: a public vote may only open once every judging round
 * that judges its entries is finalized — otherwise judges could see public
 * favourites (and vote counts) of work they are still scoring.
 *
 * The relevant rounds are the edition's "all categories" rounds plus the rounds of
 * every category in the pool (for the shortlisted / finalists pools: every category).
 */
class JudgingGuard
{
    /**
     * @param  Collection<int, int>|null  $categoryIds  the pool's categories (manual pools), null = all
     * @return Collection<int, JudgingRound>
     */
    public function relevantRounds(PublicVotingRound $round, ?Collection $categoryIds = null): Collection
    {
        $categoryIds ??= $this->poolCategories($round);

        return JudgingRound::query()->where('edition_id', $round->edition_id)
            ->when($categoryIds !== null, fn ($q) => $q->where(fn ($q) => $q->whereNull('category_id')->orWhereIn('category_id', $categoryIds)))
            ->with('category')->orderBy('category_id')->orderBy('sequence')->get();
    }

    /**
     * Why the round cannot open yet (empty when it can).
     *
     * @param  Collection<int, int>|null  $categoryIds  the pool's categories (manual pools), null = all
     * @return list<string>
     */
    public function blockers(PublicVotingRound $round, ?Collection $categoryIds = null): array
    {
        $rounds = $this->relevantRounds($round, $categoryIds);

        if ($rounds->isEmpty()) {
            return [__('These entries have not been judged yet: there is no judging round for them.')];
        }

        return $rounds->where('status', '!=', RoundStatus::Finalized)
            ->map(fn (JudgingRound $r) => __(':round (:scope) is still :status.', [
                'round' => $r->name, 'scope' => $r->scopeLabel(), 'status' => strtolower($r->status->label()),
            ]))->values()->all();
    }

    /**
     * The categories of a hand-picked pool; null (every category) for the stage-based pools.
     *
     * @return Collection<int, int>|null
     */
    private function poolCategories(PublicVotingRound $round): ?Collection
    {
        if ($round->pool !== VotingPool::Manual) {
            return null;
        }

        return $round->poolEntries()->distinct()->pluck('category_id')->map(fn ($id) => (int) $id)->values();
    }
}
