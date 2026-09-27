<?php

namespace App\Enums;

enum CouponType: string
{
    /** value = percent off the eligible subtotal (1–100). */
    case Percent = 'percent';
    /** value = minor units off, in the coupon's currency. */
    case Fixed = 'fixed';
    /** value = number of eligible entries that become free (fee waiver). */
    case FreeEntries = 'free_entries';

    public function label(): string
    {
        return match ($this) {
            self::Percent => 'Percent off',
            self::Fixed => 'Fixed amount off',
            self::FreeEntries => 'Free entries (fee waiver)',
        };
    }
}
