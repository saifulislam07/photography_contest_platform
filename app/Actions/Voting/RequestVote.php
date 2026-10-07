<?php

namespace App\Actions\Voting;

use App\Enums\EntryStatus;
use App\Mail\TemplateMail;
use App\Models\PublicVote;
use App\Models\PublicVotingEntry;
use App\Models\PublicVotingRound;
use App\Services\Voting\VoterFingerprint;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A visitor asks to vote for an entry (after Turnstile and the per-IP limit, see
 * routes/web.php): the vote is stored unconfirmed under salted hashes and a
 * confirmation link is emailed. Nothing counts until that link is used (ConfirmVote).
 *
 * The answer is the same whether or not this address already voted — only the
 * owner of the mailbox learns that, on the confirmation page.
 */
class RequestVote
{
    public function __construct(private readonly VoterFingerprint $fingerprint)
    {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(PublicVotingRound $round, string $entryCode, string $email, string $ip, ?string $userAgent): void
    {
        if (! $round->isAcceptingVotes()) {
            throw ValidationException::withMessages(['email' => __('Voting is closed.')]);
        }

        $poolEntry = PublicVotingEntry::query()->where('round_id', $round->id)
            ->whereHas('entry', fn ($q) => $q->where('code', $entryCode)->where('status', EntryStatus::Submitted))
            ->with('entry:id,code,title')->first();

        if ($poolEntry === null) {
            throw ValidationException::withMessages(['email' => __('This photograph is not part of the vote.')]);
        }

        if ($this->fingerprint->isDisposable($email)) {
            throw ValidationException::withMessages(['email' => __('Please use your own, permanent email address — temporary mailboxes cannot vote.')]);
        }

        $emailHash = $this->fingerprint->email($round, $email);

        // A few confirmation emails per address and hour: the form must not become a way to flood someone's inbox.
        if (! RateLimiter::attempt('vote-email:'.$emailHash, (int) config('voting.rate_limits.emails_per_hour'), fn () => true, 3600)) {
            throw ValidationException::withMessages(['email' => __('We already sent several links to this address. Please check your inbox (and spam folder) or try again later.')]);
        }

        $vote = PublicVote::query()->firstOrNew([
            'round_id' => $round->id,
            'entry_id' => $poolEntry->entry_id,
            'email_hash' => $emailHash,
        ]);

        if ($vote->confirmed_at !== null) {
            return; // already counted; say nothing more to whoever typed the address
        }

        $token = Str::random(48);

        $vote->fill([
            'category_id' => $poolEntry->category_id,
            'email_domain' => Str::limit($this->fingerprint->domain($email), 190, ''),
            'ip_hash' => $this->fingerprint->ip($round, $ip),
            'subnet_hash' => $this->fingerprint->subnet($round, $ip),
            'user_agent_hash' => $this->fingerprint->userAgent($round, $userAgent),
            'token_hash' => hash('sha256', $token),
            'token_expires_at' => now()->addHours((int) config('voting.token_hours')),
        ])->save();

        Mail::to($email)->queue(new TemplateMail('voting.confirm_vote', [
            'round_name' => $round->title(),
            'entry_title' => $poolEntry->entry->title ?: __('Untitled'),
            'confirm_url' => route('voting.confirm', $token),
            'hours' => (string) config('voting.token_hours'),
        ]));
    }
}
