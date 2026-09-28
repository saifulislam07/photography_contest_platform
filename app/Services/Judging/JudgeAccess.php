<?php

namespace App\Services\Judging;

use App\Enums\RoundStatus;
use App\Models\Judge;
use App\Models\JudgingRound;
use App\Models\RoundAssignment;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who may do what in the judging area. A judge reaches only open rounds of
 * editions they judge, and only their own assignments. Anything else is a
 * 404, so the area never confirms that a round or entry exists.
 */
class JudgeAccess
{
    /**
     * The user's active judge record for the round's edition, if the round is open.
     */
    public function judgeFor(User $user, JudgingRound $round): Judge
    {
        abort_unless($round->status === RoundStatus::Open, 404);

        $judge = Judge::query()->where('user_id', $user->id)->where('edition_id', $round->edition_id)->active()->first();

        abort_if($judge === null, 404);

        return $judge;
    }

    public function assignment(Judge $judge, JudgingRound $round, int $assignmentId): RoundAssignment
    {
        $assignment = RoundAssignment::query()
            ->whereKey($assignmentId)->where('round_id', $round->id)->where('judge_id', $judge->id)
            ->first();

        abort_if($assignment === null, 404);

        return $assignment;
    }

    /**
     * Count API use per judge, round and day (not individual image views).
     */
    public function record(Judge $judge, JudgingRound $round, int $scores = 0): void
    {
        $now = now();

        DB::table('judge_activity')->upsert(
            [['judge_id' => $judge->id, 'round_id' => $round->id, 'day' => $now->toDateString(), 'requests' => 1, 'scores_saved' => $scores, 'created_at' => $now, 'updated_at' => $now]],
            ['judge_id', 'round_id', 'day'],
            [
                'requests' => DB::raw('requests + 1'),
                'scores_saved' => DB::raw('scores_saved + '.max(0, $scores)),
                'updated_at' => $now,
            ],
        );
    }
}
