<?php

namespace App\Services\Marketing;

use App\Models\Order;
use App\Models\User;
use App\Services\Voting\VoterFingerprint;
use Illuminate\Support\Str;

/**
 * Heuristics against referring yourself (Phase 24). At sign-up:
 *
 * - same_person: the same mailbox written differently (case, "+tags", Gmail dots);
 * - same_ip: the new account signed up from the IP the referrer signed up or last signed in from;
 * - same_domain: both addresses on the same private domain (company or personal domain —
 *   public mailbox providers like gmail.com say nothing);
 *
 * and when the first order is paid:
 *
 * - same_payment: paid with a card or wallet the referrer has paid with (where the gateway reports it).
 */
class SelfReferralCheck
{
    public function __construct(
        private readonly VoterFingerprint $emails,
        private readonly IdentityHashes $hashes,
    ) {
        //
    }

    /**
     * Why this sign-up does not count as a referral, or null when it does.
     */
    public function atSignup(User $referrer, User $new, ?string $ipHash): ?string
    {
        if ($referrer->id === $new->id || $this->emails->normalizeEmail($referrer->email) === $this->emails->normalizeEmail($new->email)) {
            return 'same_person';
        }

        if ($ipHash !== null && in_array($ipHash, array_filter([$referrer->signup_ip_hash, $referrer->last_login_ip_hash]), true)) {
            return 'same_ip';
        }

        $domain = $this->emails->domain($new->email);

        if ($domain === $this->emails->domain($referrer->email) && ! in_array($domain, (array) config('marketing.public_email_domains'), true)) {
            return 'same_domain';
        }

        return null;
    }

    public function atPayment(User $referrer, Order $order): ?string
    {
        $paidWith = $order->payments->map(fn ($payment) => $this->hashes->payment($payment))->filter()->all();

        if ($paidWith !== [] && array_intersect($paidWith, $this->hashes->payerHashes($referrer)) !== []) {
            return 'same_payment';
        }

        return null;
    }

    public static function label(?string $reason): string
    {
        return match ($reason) {
            'same_person' => 'Same mailbox as the referrer',
            'same_ip' => 'Same IP address as the referrer',
            'same_domain' => 'Same private email domain as the referrer',
            'same_payment' => 'Paid with the referrer’s card or wallet',
            null => '',
            default => Str::headline($reason),
        };
    }
}
