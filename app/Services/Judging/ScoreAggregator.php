<?php

namespace App\Services\Judging;

use App\Data\RankedEntry;
use App\Enums\AggregationMethod;
use App\Enums\ScoringMethod;
use App\Models\JudgingRound;
use App\Models\RoundAssignment;
use App\Models\Score;

/**
 * Turns a round's scores into a ranking.
 *
 * - score rounds: mean, sum or trimmed mean (highest and lowest dropped when
 *   an entry has 4+ scores), optionally on per-judge z-scores so a strict and
 *   a generous judge weigh the same;
 * - yes/no rounds: number of yes votes;
 * - rank rounds: Borda count (a judge ranking n entries gives n − position points).
 *
 * Ties share a rank (1, 2, 2, 4) and a tie group. Entries nobody scored yet
 * rank last with a null score.
 */
class ScoreAggregator
{
    /** Scores are compared at this precision when looking for ties. */
    private const PRECISION = 6;

    /**
     * @return list<RankedEntry>
     */
    public function rank(JudgingRound $round): array
    {
        $entryIds = $round->roundEntries()->pluck('entry_id')->all();

        $assigned = RoundAssignment::query()->where('round_id', $round->id)->whereIn('entry_id', $entryIds)
            ->selectRaw('entry_id, count(*) as total')->groupBy('entry_id')->pluck('total', 'entry_id')->map(fn ($n) => (int) $n)->all();

        // Only scores of judges still assigned (a conflict removes the assignment).
        $rows = Score::query()->where('scores.round_id', $round->id)->whereIn('scores.entry_id', $entryIds)
            ->join('round_assignments', fn ($join) => $join->on('round_assignments.round_id', '=', 'scores.round_id')
                ->on('round_assignments.judge_id', '=', 'scores.judge_id')->on('round_assignments.entry_id', '=', 'scores.entry_id'))
            ->get(['scores.entry_id', 'scores.judge_id', 'scores.value', 'scores.flagged']);

        $scores = array_fill_keys($entryIds, []);
        $flags = array_fill_keys($entryIds, 0);

        foreach ($rows as $row) {
            if ($row->value !== null) {
                $scores[$row->entry_id][$row->judge_id] = (int) $row->value;
            }

            $flags[$row->entry_id] += $row->flagged ? 1 : 0;
        }

        return $this->aggregate($scores, $round->method, $round->aggregation, $round->normalize_scores, $assigned, $flags);
    }

    /**
     * The pure calculation (unit-tested on its own).
     *
     * @param  array<int, array<int, int>>  $scores  entry id => judge id => value
     * @param  array<int, int>  $assigned  entry id => number of assigned judges
     * @param  array<int, int>  $flags  entry id => number of flags
     * @return list<RankedEntry>
     */
    public function aggregate(array $scores, ScoringMethod $method, AggregationMethod $aggregation = AggregationMethod::Mean, bool $normalize = false, array $assigned = [], array $flags = []): array
    {
        $values = match ($method) {
            ScoringMethod::Score => $normalize ? $this->zScores($scores) : $scores,
            ScoringMethod::YesNo => $scores,
            ScoringMethod::Rank => $this->bordaPoints($scores),
        };

        $results = [];

        foreach ($scores as $entryId => $byJudge) {
            $list = array_values($values[$entryId] ?? []);

            $score = $list === [] ? null : match ($method) {
                ScoringMethod::YesNo => (float) count(array_filter($list, fn ($v) => $v >= 1)),
                ScoringMethod::Rank => (float) array_sum($list),
                ScoringMethod::Score => $this->combine($list, $aggregation),
            };

            $results[] = [
                'entry' => (int) $entryId,
                'score' => $score === null ? null : round($score, self::PRECISION),
                'judges' => count($byJudge),
                'missing' => max(0, ($assigned[$entryId] ?? count($byJudge)) - count($byJudge)),
                'flags' => (int) ($flags[$entryId] ?? 0),
            ];
        }

        // Highest first; unscored last; entry id keeps the order stable.
        usort($results, fn (array $a, array $b) => [$a['score'] === null, -($a['score'] ?? 0), $a['entry']] <=> [$b['score'] === null, -($b['score'] ?? 0), $b['entry']]);

        return $this->withRanks($results);
    }

    /**
     * @param  list<int|float>  $values
     */
    private function combine(array $values, AggregationMethod $aggregation): float
    {
        if ($aggregation === AggregationMethod::Sum) {
            return (float) array_sum($values);
        }

        if ($aggregation === AggregationMethod::TrimmedMean && count($values) >= 4) {
            sort($values);
            $values = array_slice($values, 1, -1);
        }

        return array_sum($values) / count($values);
    }

    /**
     * Each judge's scores as z-scores against that judge's own mean and
     * standard deviation in the round (a judge with no spread gives 0).
     *
     * @param  array<int, array<int, int>>  $scores
     * @return array<int, array<int, float>>
     */
    private function zScores(array $scores): array
    {
        $byJudge = [];

        foreach ($scores as $entryId => $judges) {
            foreach ($judges as $judgeId => $value) {
                $byJudge[$judgeId][] = $value;
            }
        }

        $stats = array_map(function (array $values) {
            $mean = array_sum($values) / count($values);
            $variance = array_sum(array_map(fn ($v) => ($v - $mean) ** 2, $values)) / count($values);

            return ['mean' => $mean, 'sd' => sqrt($variance)];
        }, $byJudge);

        $normalised = [];

        foreach ($scores as $entryId => $judges) {
            foreach ($judges as $judgeId => $value) {
                $sd = $stats[$judgeId]['sd'];
                $normalised[$entryId][$judgeId] = $sd > 0 ? ($value - $stats[$judgeId]['mean']) / $sd : 0.0;
            }
        }

        return $normalised;
    }

    /**
     * Borda: a judge who ranked n entries gives n − position points (1st = n − 1).
     *
     * @param  array<int, array<int, int>>  $scores  value = position (1 = best)
     * @return array<int, array<int, int>>
     */
    private function bordaPoints(array $scores): array
    {
        $ranked = [];

        foreach ($scores as $judges) {
            foreach (array_keys($judges) as $judgeId) {
                $ranked[$judgeId] = ($ranked[$judgeId] ?? 0) + 1;
            }
        }

        $points = [];

        foreach ($scores as $entryId => $judges) {
            foreach ($judges as $judgeId => $position) {
                $points[$entryId][$judgeId] = max(0, $ranked[$judgeId] - $position);
            }
        }

        return $points;
    }

    /**
     * Competition ranking (1, 2, 2, 4) with a group number for each tie.
     *
     * @param  list<array{entry: int, score: float|null, judges: int, missing: int, flags: int}>  $sorted
     * @return list<RankedEntry>
     */
    private function withRanks(array $sorted): array
    {
        $counts = [];

        foreach ($sorted as $row) {
            $key = $row['score'] === null ? 'none' : (string) $row['score'];
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $ranked = [];
        $groups = [];
        $rank = 0;
        $previous = false;

        foreach ($sorted as $index => $row) {
            $key = $row['score'] === null ? 'none' : (string) $row['score'];

            if ($key !== $previous) {
                $rank = $index + 1;
                $previous = $key;
            }

            $group = null;

            if ($counts[$key] > 1 && $row['score'] !== null) {
                $group = $groups[$key] ??= count($groups) + 1;
            }

            $ranked[] = new RankedEntry($row['entry'], $row['score'], $row['judges'], $row['missing'], $row['flags'], $rank, $group);
        }

        return $ranked;
    }
}
