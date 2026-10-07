<?php

namespace App\Jobs;

use App\Mail\TemplateMail;
use App\Models\PublicVotingEntry;
use App\Models\PublicVotingRound;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * Once a People's Choice round is public, every photographer in its pool gets one
 * email with the voting page of each of their entries to share. Pool entries are
 * marked notified_at, so a retried job never mails anyone twice.
 */
class NotifyVotingEntrants implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** voting:sync dispatches every minute until the round is marked notified. */
    public int $uniqueFor = 3600;

    public function __construct(public readonly PublicVotingRound $round)
    {
        $this->onQueue('mail');
    }

    public function uniqueId(): string
    {
        return (string) $this->round->id;
    }

    public function handle(): void
    {
        $round = $this->round->fresh(['edition']);

        if ($round === null || ! $round->isAcceptingVotes()) {
            return; // never before the round is public
        }

        PublicVotingEntry::query()->where('round_id', $round->id)->whereNull('notified_at')
            ->with(['entry.user', 'entry.images' => fn ($q) => $q->limit(1), 'category'])
            ->get()
            ->groupBy(fn (PublicVotingEntry $p) => $p->entry->user_id)
            ->each(function (Collection $entries) use ($round) {
                /** @var User $user */
                $user = $entries->first()->entry->user;

                if ($user->anonymized_at === null) {
                    $this->mail($user, $round, $entries);
                }

                PublicVotingEntry::query()->whereIn('id', $entries->pluck('id'))->update(['notified_at' => now()]);
            });

        if ($round->entrants_notified_at === null) {
            $round->forceFill(['entrants_notified_at' => now()])->saveQuietly();
            activity('voting')->performedOn($round)->event('entrants_notified')->log("Pool photographers of {$round->title()} emailed");
        }
    }

    /**
     * @param  Collection<int, PublicVotingEntry>  $entries
     */
    private function mail(User $user, PublicVotingRound $round, Collection $entries): void
    {
        $lines = $entries->map(fn (PublicVotingEntry $p) => '“'.($p->entry->title ?: ($p->entry->images->first()->title ?? null) ?: __('Untitled')).'” ('.$p->category->name.') — '.route('voting.entry', [$round, $p->entry->code]))
            ->values()->all();

        Mail::to($user)->queue(new TemplateMail('voting.entry_in_pool', [
            'name' => $user->name,
            'round_name' => $round->title(),
            'entries' => $lines,
            'vote_url' => route('voting.entry', [$round, $entries->first()->entry->code]),
            'closes_on' => $round->closes_at ? $round->edition->toLocal($round->closes_at)->format('j F Y, H:i').' ('.$round->edition->timezone.')' : '',
        ]));
    }
}
