<?php

namespace App\Enums;

enum EntryStatus: string
{
    /** Being built; incomplete entries are allowed. */
    case Draft = 'draft';
    /** Complete and waiting in the cart for payment. */
    case InCart = 'in_cart';
    /** In an order that is being paid; back to in_cart if the order expires or fails. */
    case PendingPayment = 'pending_payment';
    /** Paid (Phase 11); goes to judging. */
    case Submitted = 'submitted';
    case Withdrawn = 'withdrawn';
    case Rejected = 'rejected';
    case Disqualified = 'disqualified';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::InCart => 'In cart',
            self::PendingPayment => 'Awaiting payment',
            self::Submitted => 'Submitted',
            self::Withdrawn => 'Withdrawn',
            self::Rejected => 'Rejected',
            self::Disqualified => 'Disqualified',
        };
    }

    /**
     * Statuses that use up the per-category allowance.
     *
     * @return list<self>
     */
    public static function countingTowardsLimit(): array
    {
        return [self::InCart, self::PendingPayment, self::Submitted];
    }

    /**
     * Statuses whose images may still be changed.
     */
    public function imagesEditable(): bool
    {
        return in_array($this, [self::Draft, self::InCart], true);
    }
}
