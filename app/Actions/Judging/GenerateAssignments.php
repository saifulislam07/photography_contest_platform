<?php

namespace App\Actions\Judging;

use App\Data\AssignmentSummary;
use App\Models\Entry;
use App\Models\Judge;
use App\Models\JudgingRound;
use App\Models\RoundAssignment;
use App\Services\Judging\ConflictChecker;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Decides which judge sees which entry in a draft round. Replaces any earlier
 * assignments, so it can be run again until the round opens.
 *
 * - judges_per_entry null: every active judge gets every entry.
 * - judges_per_entry K: each entry goes to K judges. Entries are handled in a
 *   seeded random order and each goes to the eligible judges with the fewest
 *   entries so far, so loads differ by at most one (conflicts permitting).
 *   The round's seed makes the result repeatable.
 *
 * Conflicted pairs are never assigned (App\Services\Judging\ConflictChecker).
 */
class GenerateAssignments
{
    public function __construct(
        private readonly BuildRoundEntries $entries,
        private readonly ConflictChecker $conflicts,
    ) {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(JudgingRound $round): AssignmentSummary
    {
        if (! $round->isEditable()) {
            throw ValidationException::withMessages(['round' => __('Assignments can only be generated while the round is a draft.')]);
        }

        $this->entries->handle($round);
        $this->conflicts->flush();

        $randomizer = new Randomizer(new Mt19937($round->seed));

        /** @var list<Judge> $judges */
        $judges = $randomizer->shuffleArray(
            Judge::query()->where('edition_id', $round->edition_id)->active()->orderBy('id')->get()->all(),
        );

        if ($judges === []) {
            throw ValidationException::withMessages(['round' => __('Add active judges to this edition first.')]);
        }

        $k = $round->judges_per_entry;

        if ($k !== null && $k > count($judges)) {
            throw ValidationException::withMessages(['round' => __('The round needs :k judges per entry but the edition has :n active judges.', ['k' => $k, 'n' => count($judges)])]);
        }

        /** @var list<Entry> $entries */
        $entries = $randomizer->shuffleArray(
            Entry::query()->whereIn('id', $round->roundEntries()->select('entry_id'))->orderBy('id')->get(['id', 'user_id', 'code'])->all(),
        );

        // Tie-break between equally loaded judges by their (seeded) position.
        $rank = array_flip(array_map(fn (Judge $judge) => $judge->id, $judges));
        $loads = array_fill_keys(array_keys($rank), 0);
        $rows = [];
        $shortfalls = [];

        foreach ($entries as $entry) {
            $eligible = array_values(array_filter($judges, fn (Judge $judge) => ! $this->conflicts->isConflicted($judge, $entry)));

            if ($k !== null) {
                usort($eligible, fn (Judge $a, Judge $b) => [$loads[$a->id], $rank[$a->id]] <=> [$loads[$b->id], $rank[$b->id]]);
                $eligible = array_slice($eligible, 0, $k);

                if (count($eligible) < $k) {
                    $shortfalls[] = $entry->code;
                }
            }

            foreach ($eligible as $judge) {
                $loads[$judge->id]++;
                $rows[] = ['round_id' => $round->id, 'judge_id' => $judge->id, 'entry_id' => $entry->id];
            }
        }

        DB::transaction(function () use ($round, $rows) {
            $round->assignments()->delete();
            $now = now();

            foreach (array_chunk($rows, 1000) as $chunk) {
                RoundAssignment::query()->insert(array_map(fn (array $row) => [...$row, 'created_at' => $now, 'updated_at' => $now], $chunk));
            }

            $round->forceFill(['assignments_generated_at' => $now])->save();
        });

        activity('judging')->performedOn($round)->event('assignments_generated')
            ->withProperties(['entries' => count($entries), 'assignments' => count($rows), 'shortfalls' => $shortfalls])
            ->log("Assignments generated for {$round->name}");

        return new AssignmentSummary(count($entries), count($rows), $loads, $shortfalls);
    }
}
