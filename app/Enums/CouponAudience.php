<?php

namespace App\Enums;

enum CouponAudience: string
{
    case Anyone = 'anyone';
    /** Never paid for an entry in a previous edition. */
    case FirstTime = 'first_time';
    /** Paid for an entry in a previous edition. */
    case Returning = 'returning';

    public function label(): string
    {
        return match ($this) {
            self::Anyone => 'Anyone',
            self::FirstTime => 'First-time entrants',
            self::Returning => 'Returning entrants',
        };
    }
}
