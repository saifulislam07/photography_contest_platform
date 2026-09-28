<?php

namespace App\Actions\Judging;

use App\Enums\RoundStatus;
use App\Models\ConflictOfInterest;
use App\Models\Entry;
use App\Models\Judge;
use App\Models\JudgingRound;
use App\Models\RoundAssignment;
use App\Models\User;
use App\Services\Judging\ConflictChecker;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records a conflict of interest (a whole entrant, or one entry) and removes
 * the judge from every affected entry in draft and open rounds. In rounds
 * with K judges per entry the entry is handed to the least-loaded eligible
 * judge instead.
 *
 * PHASE 16: when scores exist, the conflicted judge's scores for these
 * entries are discarded too.
 */
class DeclareConflict
{
    public function __construct(private readonly ConflictChecker $conflicts)
    {
        //
    }

    /**
     * @param  'judge'|'admin'  $declaredBy
     * @return array{conflict: ConflictOfInterest, removed: int, reassigned: int}
     *
     * @throws ValidationException
     */
    public function handle(Judge $judge, ?User $entrant, ?Entry $entry, string $reason, string $declaredBy, ?User $actor): array
    {
        if ($entrant === null && $entry === null) {
            throw ValidationException::withMessages(['entrant' => __('Name an entrant or an entry.')]);
        }

        if ($entry !== null && $entry->edition_id !== $judge->edition_id) {
            throw ValidationException::withMessages(['entry' => __('That entry is not in this edition.')]);
        }

        return DB::transaction(function () use ($judge, $entrant, $entry, $reason, $declaredBy, $actor) {
            $conflict = ConflictOfInterest::query()->create([
                'judge_id' => $judge->id,
                'edition_id' => $judge->edition_id,
                'user_id' => $entrant?->id,
                'entry_id' => $entry?->id,
                'reason' => mb_substr(trim($reason), 0, 500),
                'declared_by' => $declaredBy,
                'declared_by_user_id' => $actor?->id,
            ]);
            $this->conflicts->flush();

            $affected = RoundAssignment::query()
                ->where('judge_id', $judge->id)
                ->whereHas('round', fn ($q) => $q->whereIn('status', [RoundStatus::Draft, RoundStatus::Open]))
                ->whereHas('entry', fn ($q) => $q->where(fn ($inner) => $inner
                    ->when($entry, fn ($x) => $x->orWhere('id', $entry?->id))
                    ->when($entrant, fn ($x) => $x->orWhere('user_id', $entrant?->id))))
                ->with(['round', 'entry'])
                ->get();

            $reassigned = 0;

            foreach ($affected as $assignment) {
                $assignment->delete();

                if ($assignment->round->isKMode() && ($replacement = $this->replacement($assignment->round, $assignment->entry))) {
                    RoundAssignment::query()->create(['round_id' => $assignment->round_id, 'judge_id' => $replacement->id, 'entry_id' => $assignment->entry_id]);
                    $reassigned++;
                }
            }

            activity('judging')->causedBy($actor)->performedOn($conflict)->event('conflict_declared')
                ->withProperties(['removed' => $affected->count(), 'reassigned' => $reassigned])
                ->log('Conflict of interest declared');

            return ['conflict' => $conflict, 'removed' => $affected->count(), 'reassigned' => $reassigned];
        });
    }

    /**
     * The eligible judge with the fewest entries in the round who is not yet on this entry.
     */
    private function replacement(JudgingRound $round, Entry $entry): ?Judge
    {
        $taken = $round->assignments()->where('entry_id', $entry->id)->pluck('judge_id')->all();
        $loads = $round->assignments()->selectRaw('judge_id, count(*) as aggregate')->groupBy('judge_id')->pluck('aggregate', 'judge_id');

        return Judge::query()->where('edition_id', $round->edition_id)->active()->orderBy('id')->get()
            ->reject(fn (Judge $judge) => in_array($judge->id, $taken, true) || $this->conflicts->isConflicted($judge, $entry))
            ->sortBy(fn (Judge $judge) => [(int) ($loads[$judge->id] ?? 0), $judge->id])
            ->first();
    }
}
