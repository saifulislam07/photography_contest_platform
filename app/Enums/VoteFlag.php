<?php

namespace App\Enums;

/**
 * Why a confirmed vote looks suspicious (App\Services\Voting\VoteScanner). A flag
 * never removes a vote: staff review it and void it with a reason.
 */
enum VoteFlag: string
{
    case SameIp = 'same_ip';
    case SameSubnet = 'same_subnet';
    case Burst = 'burst';
    case SameUserAgent = 'same_user_agent';
    case NoUserAgent = 'no_user_agent';

    public function label(): string
    {
        return match ($this) {
            self::SameIp => 'Same IP address',
            self::SameSubnet => 'Same network',
            self::Burst => 'Burst of votes',
            self::SameUserAgent => 'Repeated browser',
            self::NoUserAgent => 'No browser signature',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::SameIp => 'Many confirmed votes were cast or confirmed from one IP address.',
            self::SameSubnet => 'Many confirmed votes came from one network (/24 or /48).',
            self::Burst => 'One entry received many votes within a few minutes.',
            self::SameUserAgent => 'One browser signature cast most of the votes for an entry, many times over.',
            self::NoUserAgent => 'The request had no user agent, which real browsers always send.',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::SameIp, self::Burst => 'red',
            self::SameSubnet, self::SameUserAgent => 'amber',
            self::NoUserAgent => 'violet',
        };
    }
}
