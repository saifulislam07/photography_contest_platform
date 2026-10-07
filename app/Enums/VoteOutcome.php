<?php

namespace App\Enums;

/**
 * What happened when a voter used their confirmation link (App\Actions\Voting\ConfirmVote).
 */
enum VoteOutcome: string
{
    case Confirmed = 'confirmed';
    case AlreadyConfirmed = 'already_confirmed';
    case CategoryFull = 'category_full';
    case Expired = 'expired';
    case Closed = 'closed';
    case Unavailable = 'unavailable';
    case Invalid = 'invalid';

    public function counts(): bool
    {
        return in_array($this, [self::Confirmed, self::AlreadyConfirmed], true);
    }

    public function message(): string
    {
        return match ($this) {
            self::Confirmed => 'Thank you — your vote is counted.',
            self::AlreadyConfirmed => 'Your vote was already confirmed and is counted.',
            self::CategoryFull => 'You have already used your vote in this category, so this one was not counted.',
            self::Expired => 'This link has expired. Please vote again to get a new one.',
            self::Closed => 'Voting closed before this vote was confirmed, so it was not counted.',
            self::Unavailable => 'This photograph is no longer part of the vote.',
            self::Invalid => 'This confirmation link is not valid. Please check that you copied all of it.',
        };
    }
}
