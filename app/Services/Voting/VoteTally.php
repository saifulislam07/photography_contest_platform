<?php

namespace App\Services\Voting;

use App\Enums\EntryStatus;
use App\Models\PublicVote;
use App\Models\PublicVotingEntry;
use App\Models\PublicVotingRound;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The People's Choice result: confirmed, not voided votes per entry. recount() writes
 * them to public_voting_entries.votes_count after every confirmation, void or restore
 * (one atomic UPDATE, safe under concurrent votes); ranking() orders the pool by them.
 */
class VoteTally
{
    /**
     * @param  list<int>|null  $entryIds  only these entries (null = the whole pool)
     */
    public function recount(PublicVotingRound $round, ?array $entryIds = null): void
    {
        $counted = PublicVote::query()->selectRaw('count(*)')
            ->whereColumn('public_votes.round_id', 'public_voting_entries.round_id')
            ->whereColumn('public_votes.entry_id', 'public_voting_entries.entry_id')
            ->whereNotNull('public_votes.confirmed_at')->whereNull('public_votes.voided_at');

        PublicVotingEntry::query()->where('round_id', $round->id)
            ->when($entryIds !== null, fn ($q) => $q->whereIn('entry_id', $entryIds))
            ->update(['votes_count' => DB::raw('('.$counted->toRawSql().')'), 'updated_at' => now()]);
    }

    /**
     * The pool ranked per category (most votes first; equal counts share a rank), with
     * the votes waiting for review and the voided ones per entry.
     *
     * @return list<array{category: array{id: int, name: string}, entries: list<array{poolEntry: PublicVotingEntry, rank: int, votes: int, flagged: int, voided: int}>}>
     */
    public function ranking(PublicVotingRound $round): array
    {
        $pool = $this->pool($round);
        $review = $this->reviewCounts($round);

        return $pool->sortBy(fn (PublicVotingEntry $p) => [$p->category->sort_order, $p->category_id])->groupBy('category_id')
            ->map(fn ($entries) => [
                'category' => ['id' => (int) $entries->first()->category_id, 'name' => (string) $entries->first()->category->name],
                'entries' => $this->ranked($entries->values()->all(), $review),
            ])->values()->all();
    }

    /**
     * The whole pool ranked together (for an overall People's Choice prize).
     *
     * @return list<array{poolEntry: PublicVotingEntry, rank: int, votes: int, flagged: int, voided: int}>
     */
    public function overall(PublicVotingRound $round): array
    {
        return $this->ranked($this->pool($round)->all(), $this->reviewCounts($round));
    }

    /**
     * The leaders for a prize: the whole pool, or one category for a category prize.
     *
     * @return list<int> entry ids sharing the top rank (empty when nobody has a vote)
     */
    public function leaders(PublicVotingRound $round, ?int $categoryId): array
    {
        $ranked = $this->ranked(
            $this->pool($round)->when($categoryId !== null, fn ($pool) => $pool->where('category_id', $categoryId))->all(),
            ['flagged' => [], 'voided' => []],
        );

        return array_values(array_map(
            fn (array $row) => $row['poolEntry']->entry_id,
            array_filter($ranked, fn (array $row) => $row['rank'] === 1 && $row['votes'] > 0),
        ));
    }

    /**
     * Totals for the admin overview.
     *
     * @return array{counted: int, pending: int, voided: int, flagged: int, voters: int}
     */
    public function totals(PublicVotingRound $round): array
    {
        $row = PublicVote::query()->where('round_id', $round->id)->toBase()->selectRaw(implode(', ', [
            'sum(confirmed_at is not null and voided_at is null) as counted',
            'sum(confirmed_at is null) as pending',
            'sum(voided_at is not null) as voided',
            'sum(confirmed_at is not null and flagged_at is not null and reviewed_at is null and voided_at is null) as flagged',
            'count(distinct case when confirmed_at is not null then email_hash end) as voters',
        ]))->first();

        return [
            'counted' => (int) ($row->counted ?? 0),
            'pending' => (int) ($row->pending ?? 0),
            'voided' => (int) ($row->voided ?? 0),
            'flagged' => (int) ($row->flagged ?? 0),
            'voters' => (int) ($row->voters ?? 0),
        ];
    }

    /**
     * Pool entries still in the running (withdrawn or disqualified entries drop out).
     *
     * @return Collection<int, PublicVotingEntry>
     */
    private function pool(PublicVotingRound $round): Collection
    {
        return PublicVotingEntry::query()->where('round_id', $round->id)
            ->whereHas('entry', fn ($q) => $q->where('status', EntryStatus::Submitted))
            ->with(['category', 'entry.user:id,name', 'entry.images' => fn ($q) => $q->with('upload')->limit(1)])
            ->get();
    }

    /**
     * @return array{flagged: array<int, int>, voided: array<int, int>}
     */
    private function reviewCounts(PublicVotingRound $round): array
    {
        $rows = PublicVote::query()->where('round_id', $round->id)->whereNotNull('confirmed_at')->toBase()
            ->selectRaw('entry_id, sum(flagged_at is not null and reviewed_at is null and voided_at is null) as flagged, sum(voided_at is not null) as voided')
            ->groupBy('entry_id')->get();

        return [
            'flagged' => $rows->mapWithKeys(fn ($r) => [(int) $r->entry_id => (int) $r->flagged])->all(),
            'voided' => $rows->mapWithKeys(fn ($r) => [(int) $r->entry_id => (int) $r->voided])->all(),
        ];
    }

    /**
     * Competition ranking ("1, 2, 2, 4"); ties keep the entry-code order.
     *
     * @param  list<PublicVotingEntry>  $entries
     * @param  array{flagged: array<int, int>, voided: array<int, int>}  $review
     * @return list<array{poolEntry: PublicVotingEntry, rank: int, votes: int, flagged: int, voided: int}>
     */
    private function ranked(array $entries, array $review): array
    {
        usort($entries, fn (PublicVotingEntry $a, PublicVotingEntry $b) => [$b->votes_count, $a->entry->code] <=> [$a->votes_count, $b->entry->code]);

        $rows = [];
        $rank = 0;
        $previous = null;

        foreach ($entries as $i => $poolEntry) {
            if ($poolEntry->votes_count !== $previous) {
                $rank = $i + 1;
                $previous = $poolEntry->votes_count;
            }

            $rows[] = [
                'poolEntry' => $poolEntry,
                'rank' => $rank,
                'votes' => $poolEntry->votes_count,
                'flagged' => $review['flagged'][$poolEntry->entry_id] ?? 0,
                'voided' => $review['voided'][$poolEntry->entry_id] ?? 0,
            ];
        }

        return $rows;
    }
}
