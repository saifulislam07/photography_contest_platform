<?php

namespace App\Services\Judging;

use App\Data\RankedEntry;
use App\Enums\AdvanceRule;
use App\Models\JudgingRound;

/**
 * Which entries of a ranking go on to the next round: the round's advance rule
 * draws the cut line, then admins' manual include / exclude decisions apply.
 * Ties at the cut line all go through (reported as tieAtCut).
 */
class AdvanceSelector
{
    /**
     * @param  list<RankedEntry>  $ranking
     * @param  array<int, string>  $decisions  entry id => include | exclude
     * @return array{byRule: list<int>, selected: list<int>, tieAtCut: bool, limit: int|null}
     */
    public function select(array $ranking, JudgingRound $round, array $decisions = []): array
    {
        $scored = array_values(array_filter($ranking, fn (RankedEntry $r) => $r->score !== null));
        $value = (float) ($round->advance_value ?? 0);
        $limit = null;

        $byRule = match ($round->advance_rule) {
            AdvanceRule::TopN => $this->top($scored, $limit = max(0, (int) $value)),
            AdvanceRule::TopPercent => $this->top($scored, $limit = (int) ceil(count($ranking) * $value / 100)),
            AdvanceRule::MinScore => array_values(array_filter($scored, fn (RankedEntry $r) => $r->score >= $value)),
            AdvanceRule::Manual => [],
        };

        $byRuleIds = array_map(fn (RankedEntry $r) => $r->entryId, $byRule);
        $selected = array_values(array_unique([
            ...array_filter($byRuleIds, fn (int $id) => ($decisions[$id] ?? null) !== 'exclude'),
            ...array_keys(array_filter($decisions, fn (string $d) => $d === 'include')),
        ]));

        // Keep ranking order.
        $order = array_flip(array_map(fn (RankedEntry $r) => $r->entryId, $ranking));
        usort($selected, fn (int $a, int $b) => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));

        return [
            'byRule' => $byRuleIds,
            'selected' => $selected,
            'tieAtCut' => $limit !== null && count($byRule) > $limit,
            'limit' => $limit,
        ];
    }

    /**
     * Everyone ranked within the first $n places (ties at place $n included).
     *
     * @param  list<RankedEntry>  $scored
     * @return list<RankedEntry>
     */
    private function top(array $scored, int $n): array
    {
        return $n <= 0 ? [] : array_values(array_filter($scored, fn (RankedEntry $r) => $r->rank <= $n));
    }
}
