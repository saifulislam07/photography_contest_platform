<?php

namespace App\Services\Judging;

use App\Models\ConflictOfInterest;
use App\Models\Entry;
use App\Models\Judge;

/**
 * Which entries a judge must never judge: entries named in a conflict, every
 * entry of an entrant named in a conflict, and the judge's own entries.
 */
class ConflictChecker
{
    /** @var array<int, array{users: array<int, true>, entries: array<int, true>}> */
    private array $cache = [];

    public function isConflicted(Judge $judge, Entry $entry): bool
    {
        $rules = $this->rules($judge);

        return isset($rules['entries'][$entry->id]) || isset($rules['users'][$entry->user_id]);
    }

    /**
     * Forget cached rules (after a conflict was declared).
     */
    public function flush(): void
    {
        $this->cache = [];
    }

    /**
     * @return array{users: array<int, true>, entries: array<int, true>}
     */
    private function rules(Judge $judge): array
    {
        return $this->cache[$judge->id] ??= (function () use ($judge) {
            $conflicts = ConflictOfInterest::query()->where('judge_id', $judge->id)->where('edition_id', $judge->edition_id)->get(['user_id', 'entry_id']);

            // A judge never judges their own work.
            $users = [$judge->user_id => true];

            foreach ($conflicts->pluck('user_id')->filter() as $id) {
                $users[(int) $id] = true;
            }

            $entries = [];

            foreach ($conflicts->pluck('entry_id')->filter() as $id) {
                $entries[(int) $id] = true;
            }

            return ['users' => $users, 'entries' => $entries];
        })();
    }
}
