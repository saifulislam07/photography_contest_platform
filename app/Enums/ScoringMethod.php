<?php

namespace App\Enums;

enum ScoringMethod: string
{
    case Score = 'score';
    case YesNo = 'yes_no';
    case Rank = 'rank';

    public function label(): string
    {
        return match ($this) {
            self::Score => 'Score on a scale',
            self::YesNo => 'Yes / no',
            self::Rank => 'Ranking',
        };
    }

    public function usesScale(): bool
    {
        return $this === self::Score;
    }
}
