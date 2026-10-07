<?php

namespace App\Enums;

/**
 * draft → open → closed. An open round takes votes between opens_at and closes_at;
 * a closed round can be reopened while its closing date is still ahead.
 */
enum VotingStatus: string
{
    case Draft = 'draft';
    case Open = 'open';
    case Closed = 'closed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Open => 'green',
            self::Closed => 'blue',
        };
    }
}
