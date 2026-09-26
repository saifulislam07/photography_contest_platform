<?php

namespace App\Enums;

enum ColorMode: string
{
    case Any = 'any';
    case Monochrome = 'monochrome';

    public function label(): string
    {
        return match ($this) {
            self::Any => 'Colour or monochrome',
            self::Monochrome => 'Monochrome only',
        };
    }
}
