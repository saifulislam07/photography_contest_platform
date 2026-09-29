<?php

namespace App\Enums;

enum PayoutStatus: string
{
    case AwaitingDetails = 'awaiting_details';
    case DetailsReceived = 'details_received';
    case Processing = 'processing';
    case Paid = 'paid';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingDetails => 'Waiting for payment details',
            self::DetailsReceived => 'Details received',
            self::Processing => 'Processing',
            self::Paid => 'Paid',
            self::Failed => 'Failed',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::AwaitingDetails => 'amber',
            self::DetailsReceived => 'blue',
            self::Processing => 'violet',
            self::Paid => 'green',
            self::Failed => 'red',
        };
    }

    /**
     * The winner may (re)enter details: before payment starts, or after it failed.
     */
    public function acceptsDetails(): bool
    {
        return in_array($this, [self::AwaitingDetails, self::DetailsReceived, self::Failed], true);
    }
}
