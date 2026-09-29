<?php

namespace App\Actions\Results;

use App\Enums\EntryStatus;
use App\Enums\ResultStage;
use App\Enums\RoundStage;
use App\Models\Award;
use App\Models\Edition;
use App\Models\Entry;
use App\Models\EntryResult;
use App\Models\JudgingRound;
use App\Models\RoundEntry;
use Illuminate\Support\Facades\DB;

/**
 * Works out every submitted entry's result from the judging:
 *
 * - being in a round of stage X reaches X (screening reaches nothing);
 * - advancing out of a round reaches the next stage (screening → longlisted,
 *   longlist → shortlisted, shortlist/final → finalist);
 * - an award makes the entry a winner or an honorable mention.
 *
 * Rank and score come from the last round the entry was in (or the prize rank
 * for award winners). Staff overrides are kept; only computed_stage moves.
 * Entries that are no longer submitted (disqualified, withdrawn…) lose their result.
 */
class ComputeResults
{
    /**
     * @return array<string, int> stage value => count
     */
    public function handle(Edition $edition): array
    {
        $rounds = JudgingRound::query()->where('edition_id', $edition->id)->get()->keyBy('id');
        $awards = Award::query()->where('edition_id', $edition->id)->with('prize')->get()->groupBy('entry_id');

        /** @var array<int, list<RoundEntry>> $reached entry id => its round rows */
        $reached = [];
        foreach (RoundEntry::query()->whereIn('round_id', $rounds->keys())->get() as $row) {
            $reached[$row->entry_id][] = $row;
        }

        $entryIds = Entry::query()->where('edition_id', $edition->id)->where('status', EntryStatus::Submitted)->pluck('id');
        $existing = EntryResult::query()->where('edition_id', $edition->id)->get()->keyBy('entry_id');
        $counts = array_fill_keys(array_map(fn (ResultStage $s) => $s->value, ResultStage::cases()), 0);

        DB::transaction(function () use ($edition, $rounds, $awards, $reached, $entryIds, $existing, &$counts) {
            EntryResult::query()->where('edition_id', $edition->id)->whereNotIn('entry_id', $entryIds)->delete();

            foreach ($entryIds as $entryId) {
                $stage = ResultStage::NotSelected;
                $last = null;

                foreach ($reached[$entryId] ?? [] as $row) {
                    $round = $rounds[$row->round_id];
                    $stage = ResultStage::max($stage, ResultStage::forRound($round->stage));

                    if ($row->advanced_at !== null) {
                        $stage = ResultStage::max($stage, ResultStage::afterRound($round->stage));
                    }

                    // The furthest round: latest stage, then latest sequence.
                    $order = fn (JudgingRound $r) => [array_search($r->stage, RoundStage::cases(), true), $r->sequence];

                    if ($last === null || $order($round) > $order($rounds[$last->round_id])) {
                        $last = $row;
                    }
                }

                $rank = $last?->final_rank;
                $score = $last?->final_score;

                foreach ($awards[$entryId] ?? [] as $award) {
                    $stage = ResultStage::max($stage, $award->level);
                }

                $result = $existing[$entryId] ?? new EntryResult(['entry_id' => $entryId, 'edition_id' => $edition->id]);
                $result->computed_stage = $stage;
                // Award holders are ranked by their best prize.
                $result->rank = $awards->has($entryId) ? (int) $awards[$entryId]->min(fn (Award $a) => $a->prize->rank) : $rank;
                $result->score = $score;

                if (! $result->isOverridden()) {
                    $result->stage = $stage;
                }

                $result->save();
                $counts[$result->stage->value]++;
            }
        });

        return $counts;
    }
}
