<?php

namespace App\Enums;

/**
 * What staff can do to a submitted entry. Every action needs a reason, is
 * logged and emails the entrant.
 */
enum ModerationAction: string
{
    case Reject = 'reject';
    case Disqualify = 'disqualify';
    case Restore = 'restore';
    case Withdraw = 'withdraw';

    public function label(): string
    {
        return match ($this) {
            self::Reject => 'Reject',
            self::Disqualify => 'Disqualify',
            self::Restore => 'Restore',
            self::Withdraw => 'Withdraw (on request)',
        };
    }

    public function permission(): string
    {
        return $this === self::Withdraw ? 'entries.update' : 'entries.moderate';
    }

    /**
     * @return list<EntryStatus>
     */
    public function allowedFrom(): array
    {
        return match ($this) {
            self::Reject, self::Disqualify, self::Withdraw => [EntryStatus::Submitted],
            self::Restore => [EntryStatus::Rejected, EntryStatus::Disqualified, EntryStatus::Withdrawn],
        };
    }

    public function targetStatus(): EntryStatus
    {
        return match ($this) {
            self::Reject => EntryStatus::Rejected,
            self::Disqualify => EntryStatus::Disqualified,
            self::Restore => EntryStatus::Submitted,
            self::Withdraw => EntryStatus::Withdrawn,
        };
    }

    public function templateKey(): string
    {
        return match ($this) {
            self::Reject => 'entry.rejected',
            self::Disqualify => 'entry.disqualified',
            self::Restore => 'entry.restored',
            self::Withdraw => 'entry.withdrawn',
        };
    }

    public function pastTense(): string
    {
        return match ($this) {
            self::Reject => 'rejected',
            self::Disqualify => 'disqualified',
            self::Restore => 'restored',
            self::Withdraw => 'withdrawn',
        };
    }
}
