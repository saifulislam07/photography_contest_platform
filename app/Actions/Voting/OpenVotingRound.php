<?php

namespace App\Actions\Voting;

use App\Enums\VotingPool;
use App\Enums\VotingStatus;
use App\Jobs\BuildVotingImages;
use App\Jobs\NotifyVotingEntrants;
use App\Models\Entry;
use App\Models\PublicVotingEntry;
use App\Models\PublicVotingRound;
use App\Models\User;
use App\Services\Gallery\GalleryCache;
use App\Services\Voting\JudgingGuard;
use App\Services\Voting\PoolCandidates;
use App\Services\Voting\VotingGallery;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opens (or reopens) a People's Choice round. Refused while any judging round of
 * its entries is not finalized (JudgingGuard) — the blind-judging protection. On the
 * first opening a stage pool takes its entries from the current results; a
 * hand-picked pool must already have entries. The pool is fixed from then on.
 */
class OpenVotingRound
{
    public function __construct(
        private readonly JudgingGuard $guard,
        private readonly PoolCandidates $candidates,
        private readonly GalleryCache $cache,
    ) {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(PublicVotingRound $round, User $actor): PublicVotingRound
    {
        if ($round->status === VotingStatus::Open) {
            throw ValidationException::withMessages(['open' => __('This vote is already open.')]);
        }

        $opensAt = $round->opens_at ?? now();

        if ($round->closes_at === null || ! $round->closes_at->isFuture() || $round->closes_at->lte($opensAt)) {
            throw ValidationException::withMessages(['open' => __('Set a closing date in the future (after the opening date) first.')]);
        }

        // The pool's categories: every category for the stage pools, the picked ones otherwise.
        $categories = $round->pool === VotingPool::Manual ? $round->poolEntries()->distinct()->pluck('category_id')->map(fn ($id) => (int) $id)->values() : null;

        if ($blockers = $this->guard->blockers($round, $categories)) {
            throw ValidationException::withMessages(['open' => [__('Judging is not finished for these entries — the vote can open once every judging round is finalized.'), ...$blockers]]);
        }

        $firstOpening = $round->status === VotingStatus::Draft;

        DB::transaction(function () use ($round, $actor, $opensAt, $firstOpening) {
            if ($firstOpening && $round->pool !== VotingPool::Manual) {
                $this->snapshot($round);
            }

            if (! $round->poolEntries()->exists()) {
                throw ValidationException::withMessages(['open' => __('The pool is empty: no entry qualifies for this vote.')]);
            }

            $round->forceFill([
                'status' => VotingStatus::Open,
                'opens_at' => $opensAt,
                'opened_at' => $round->opened_at ?? now(),
                'opened_by' => $round->opened_by ?? $actor->id,
                'closed_at' => null,
            ])->save();

            activity('voting')->causedBy($actor)->performedOn($round)->event($firstOpening ? 'voting_opened' : 'voting_reopened')
                ->withProperties(['pool' => $round->pool->value, 'entries' => $round->poolEntries()->count(), 'opens_at' => $opensAt->toIso8601String()])
                ->log(($firstOpening ? 'Opened ' : 'Reopened ').$round->title());
        });

        if ($firstOpening) {
            BuildVotingImages::dispatch($round);
        }

        // Started already: tell the photographers now (later starts are picked up by voting:sync).
        if (! $opensAt->isFuture()) {
            NotifyVotingEntrants::dispatch($round);
        }

        $this->cache->flush();
        VotingGallery::forgetNav();

        return $round;
    }

    private function snapshot(PublicVotingRound $round): void
    {
        $round->poolEntries()->delete();

        $this->candidates->forPool($round)->each(fn (Entry $entry) => PublicVotingEntry::query()->create([
            'round_id' => $round->id,
            'entry_id' => $entry->id,
            'category_id' => $entry->category_id,
        ]));
    }
}
