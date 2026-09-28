<?php

namespace App\Enums;

enum PaymentStatus: string
{
    /** Created; the entrant is on (or on the way to) the gateway page. */
    case Initiated = 'initiated';
    /** The gateway reported something we could not confirm yet (reconciliation retries). */
    case Pending = 'pending';
    /** Confirmed by the gateway's server-side verification. */
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function isOpen(): bool
    {
        return in_array($this, [self::Initiated, self::Pending], true);
    }
}
