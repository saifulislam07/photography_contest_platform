<?php

namespace App\Actions\Judging;

use App\Actions\Results\ComputeResults;
use App\Data\RankedEntry;
use App\Enums\RoundStatus;
use App\Models\JudgingRound;
use App\Models\RoundEntry;
use App\Models\User;
use App\Services\Judging\AdvanceSelector;
use App\Services\Judging\ScoreAggregator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ends a round: stores every entry's final score and rank, marks the selected
 * entries as advanced (cut line by the round's rule, then admins' include /
 * exclude decisions), finalizes the round and fills the next draft round of
 * the same scope. Blocked while scores are missing unless the admin gives a
 * reason to override.
 */
class AdvanceRound
{
    public function __construct(
        private readonly ScoreAggregator $aggregator,
        private readonly AdvanceSelector $selector,
        private readonly BuildRoundEntries $buildEntries,
        private readonly ComputeResults $computeResults,
    ) {
        //
    }

    /**
     * @return array{selected: int, missing: int, next: JudgingRound|null}
     *
     * @throws ValidationException
     */
    public function handle(JudgingRound $round, User $actor, ?string $overrideReason = null): array
    {
        if (! in_array($round->status, [RoundStatus::Open, RoundStatus::Closed], true)) {
            throw ValidationException::withMessages(['round' => __('Only an open or closed round can advance.')]);
        }

        $ranking = $this->aggregator->rank($round);
        $missing = array_sum(array_map(fn (RankedEntry $r) => $r->missing, $ranking));

        if ($missing > 0 && blank($overrideReason)) {
            throw ValidationException::withMessages(['override_reason' => trans_choice(
                ':count score is still missing. Wait for the judges, or give a reason to advance anyway.|:count scores are still missing. Wait for the judges, or give a reason to advance anyway.',
                $missing, ['count' => $missing],
            )]);
        }

        $decisions = $round->roundEntries()->whereNotNull('manual_decision')->pluck('manual_decision', 'entry_id')->all();
        $selection = $this->selector->select($ranking, $round, $decisions);
        $selected = array_flip($selection['selected']);

        $next = DB::transaction(function () use ($round, $ranking, $selected, $actor, $missing, $overrideReason, $selection) {
            $now = now();

            foreach ($ranking as $row) {
                RoundEntry::query()->where('round_id', $round->id)->where('entry_id', $row->entryId)->update([
                    'final_score' => $row->score,
                    'final_rank' => $row->rank,
                    'advanced_at' => isset($selected[$row->entryId]) ? $now : null,
                ]);
            }

            $round->forceFill(['status' => RoundStatus::Finalized, 'advanced_at' => $now])->save();

            activity('judging')->causedBy($actor)->performedOn($round)->event('round_advanced')
                ->withProperties([
                    'selected' => $selection['selected'],
                    'by_rule' => $selection['byRule'],
                    'tie_at_cut' => $selection['tieAtCut'],
                    'missing_scores' => $missing,
                    'override_reason' => $missing > 0 ? $overrideReason : null,
                ])
                ->log("Round {$round->name} finalized: ".count($selection['selected']).' entries advance');

            $next = JudgingRound::query()->sameScopeAs($round)->where('sequence', '>', $round->sequence)
                ->orderBy('sequence')->first();

            if ($next !== null && $next->isEditable()) {
                $this->buildEntries->handle($next);
            }

            return $next;
        });

        // Keep the (embargoed) entry results in step, e.g. for choosing award winners.
        $this->computeResults->handle($round->edition);

        return ['selected' => count($selection['selected']), 'missing' => $missing, 'next' => $next];
    }
}
