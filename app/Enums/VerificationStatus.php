<?php

namespace App\Enums;

enum VerificationStatus: string
{
    case Requested = 'requested';
    case Submitted = 'submitted';
    case Verified = 'verified';
    case Failed = 'failed';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Waiting for the entrant',
            self::Submitted => 'Files received',
            self::Verified => 'Verified',
            self::Failed => 'Failed',
            self::Expired => 'Expired — decide',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Requested => 'blue',
            self::Submitted => 'violet',
            self::Verified => 'green',
            self::Failed => 'red',
            self::Expired => 'amber',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Requested, self::Submitted, self::Expired], true);
    }
}
