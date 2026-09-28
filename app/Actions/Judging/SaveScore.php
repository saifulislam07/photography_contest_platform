<?php

namespace App\Actions\Judging;

use App\Enums\RoundStatus;
use App\Enums\ScoringMethod;
use App\Models\RoundAssignment;
use App\Models\Score;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves a judge's score for one assignment (upsert). Only fields present in
 * $data change, so a comment or a flag can be saved without a value.
 *
 * Offline retries: the browser sends the time of the change as `revision`;
 * a save older than the stored one is ignored, so a late retry never
 * overwrites a newer score.
 */
class SaveScore
{
    /**
     * @param  array{value?: int|null, comment?: string|null, flagged?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(RoundAssignment $assignment, array $data, ?int $revision): Score
    {
        $round = $assignment->round;

        if ($round->status !== RoundStatus::Open) {
            throw ValidationException::withMessages(['round' => __('This round is closed; scores can no longer change.')]);
        }

        if (array_key_exists('value', $data) && $data['value'] !== null) {
            $this->validateValue($assignment, (int) $data['value']);
        }

        return DB::transaction(function () use ($assignment, $data, $revision) {
            $score = Score::query()->lockForUpdate()->firstOrNew([
                'round_id' => $assignment->round_id,
                'judge_id' => $assignment->judge_id,
                'entry_id' => $assignment->entry_id,
            ]);

            if ($revision !== null && $score->client_revision !== null && $revision < $score->client_revision) {
                return $score; // an older offline change arriving late
            }

            foreach (['value', 'comment', 'flagged'] as $field) {
                if (array_key_exists($field, $data)) {
                    $score->setAttribute($field, $field === 'comment' ? (filled($data[$field]) ? trim((string) $data[$field]) : null) : $data[$field]);
                }
            }

            $score->client_revision = $revision ?? $score->client_revision;
            $score->save();

            return $score;
        });
    }

    /**
     * @throws ValidationException
     */
    private function validateValue(RoundAssignment $assignment, int $value): void
    {
        $round = $assignment->round;

        $valid = match ($round->method) {
            ScoringMethod::Score => $value >= $round->scale_min && $value <= $round->scale_max,
            ScoringMethod::YesNo => in_array($value, [0, 1], true),
            ScoringMethod::Rank => $value >= 1 && $value <= $round->assignments()->where('judge_id', $assignment->judge_id)->count(),
        };

        if (! $valid) {
            throw ValidationException::withMessages(['value' => match ($round->method) {
                ScoringMethod::Score => __('Score between :min and :max.', ['min' => $round->scale_min, 'max' => $round->scale_max]),
                ScoringMethod::YesNo => __('Answer yes or no.'),
                ScoringMethod::Rank => __('That rank is outside your list.'),
            }]);
        }
    }
}
