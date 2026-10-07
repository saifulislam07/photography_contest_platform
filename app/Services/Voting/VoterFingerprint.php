<?php

namespace App\Services\Voting;

use App\Models\PublicVotingRound;
use Illuminate\Support\Str;

/**
 * Salted, round-scoped hashes that recognise a voter without storing who they are:
 * HMAC-SHA256 with config('voting.hash_key'). The same email or IP gives the same
 * hash within a round (duplicate and cluster checks) and a different one in another
 * round, so votes cannot be linked across rounds.
 */
class VoterFingerprint
{
    /** Providers that ignore dots in the local part. */
    private const DOTLESS = ['gmail.com', 'googlemail.com'];

    /**
     * The address as one mailbox: lower case, without "+tags", without the dots
     * Gmail ignores — so aliases of one mailbox cannot vote twice.
     */
    public function normalizeEmail(string $email): string
    {
        $email = Str::lower(trim($email));
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        $local = Str::before($local, '+');

        if (in_array($domain, self::DOTLESS, true)) {
            $local = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }

        return $local.'@'.$domain;
    }

    public function domain(string $email): string
    {
        return Str::lower(trim(Str::afterLast($email, '@')));
    }

    /**
     * A throwaway-mailbox domain (config/voting.php), or a subdomain of one.
     */
    public function isDisposable(string $email): bool
    {
        $domain = $this->domain($email);
        /** @var list<string> $blocked */
        $blocked = config('voting.disposable_domains', []);

        foreach ($blocked as $listed) {
            if ($domain === $listed || str_ends_with($domain, '.'.$listed)) {
                return true;
            }
        }

        return false;
    }

    public function email(PublicVotingRound $round, string $email): string
    {
        return $this->hash($round, 'email', $this->normalizeEmail($email));
    }

    public function ip(PublicVotingRound $round, string $ip): string
    {
        return $this->hash($round, 'ip', $ip);
    }

    /**
     * The network around an IP: the /24 of an IPv4 address, the /48 of an IPv6 one.
     */
    public function subnet(PublicVotingRound $round, string $ip): string
    {
        $packed = @inet_pton($ip);

        if ($packed === false) {
            return $this->hash($round, 'subnet', $ip);
        }

        $prefix = strlen($packed) === 4 ? substr($packed, 0, 3) : substr($packed, 0, 6);

        return $this->hash($round, 'subnet', bin2hex($prefix));
    }

    public function userAgent(PublicVotingRound $round, ?string $userAgent): ?string
    {
        $userAgent = trim((string) $userAgent);

        return $userAgent === '' ? null : $this->hash($round, 'ua', Str::limit($userAgent, 512, ''));
    }

    private function hash(PublicVotingRound $round, string $kind, string $value): string
    {
        return hash_hmac('sha256', "{$round->id}|{$kind}|{$value}", (string) config('voting.hash_key'));
    }
}
