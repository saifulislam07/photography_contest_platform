<?php

namespace App\Enums;

enum PrivacyRequestStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Ready = 'ready';
    case Scheduled = 'scheduled';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case Expired = 'expired';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Queued',
            self::Processing => 'Processing',
            self::Ready => 'Ready to download',
            self::Scheduled => 'Scheduled',
            self::Cancelled => 'Cancelled',
            self::Completed => 'Completed',
            self::Expired => 'Expired',
            self::Failed => 'Failed',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending, self::Processing => 'blue',
            self::Ready, self::Completed => 'green',
            self::Scheduled => 'amber',
            self::Cancelled, self::Expired => 'gray',
            self::Failed => 'red',
        };
    }
}
