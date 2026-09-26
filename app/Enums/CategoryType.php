<?php

namespace App\Enums;

enum CategoryType: string
{
    case Single = 'single';
    case Series = 'series';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'Single image',
            self::Series => 'Series',
        };
    }
}
