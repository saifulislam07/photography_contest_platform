<?php

namespace App\Services\Notifications;

use Carbon\CarbonInterface;

/**
 * Which configured offset is due for a moment. Only the smallest due offset
 * counts, so a scheduler that was down (or an edition created late) sends one
 * timely reminder instead of every missed one at once.
 */
class ReminderSchedule
{
    /**
     * @param  list<int>  $offsets  hours before the target
     */
    public function dueOffset(CarbonInterface $target, array $offsets, CarbonInterface $now): ?int
    {
        if ($now->greaterThanOrEqualTo($target)) {
            return null;
        }

        $due = array_filter($offsets, fn (int $hours) => $now->greaterThanOrEqualTo($target->copy()->subHours($hours)));

        return $due === [] ? null : min($due);
    }
}
