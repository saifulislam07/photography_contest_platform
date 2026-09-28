<?php

namespace App\Enums;

/**
 * How entries move on to the next round (applied in Phase 17).
 */
enum AdvanceRule: string
{
    case TopN = 'top_n';
    case TopPercent = 'top_percent';
    case MinScore = 'min_score';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::TopN => 'Top N entries',
            self::TopPercent => 'Top percent',
            self::MinScore => 'Minimum average score',
            self::Manual => 'Chosen manually',
        };
    }

    public function needsValue(): bool
    {
        return $this !== self::Manual;
    }
}
