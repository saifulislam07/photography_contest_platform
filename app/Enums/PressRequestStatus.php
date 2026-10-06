<?php

namespace App\Enums;

/**
 * A journalist's request for the high-resolution press downloads (Phase 21).
 */
enum PressRequestStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Revoked = 'revoked';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Waiting for review',
            self::Approved => 'Approved',
            self::Rejected => 'Declined',
            self::Revoked => 'Access revoked',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Approved => 'green',
            self::Rejected, self::Revoked => 'gray',
        };
    }
}
