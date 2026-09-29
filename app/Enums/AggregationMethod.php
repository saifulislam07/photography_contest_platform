<?php

namespace App\Enums;

/**
 * How the scores of a "score" round combine per entry (yes/no rounds count yes
 * votes, rank rounds use a Borda count).
 */
enum AggregationMethod: string
{
    case Mean = 'mean';
    case Sum = 'sum';
    case TrimmedMean = 'trimmed_mean';

    public function label(): string
    {
        return match ($this) {
            self::Mean => 'Mean',
            self::Sum => 'Sum',
            self::TrimmedMean => 'Trimmed mean (drops highest and lowest with 4+ judges)',
        };
    }
}
