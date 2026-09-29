<?php

namespace App\Jobs;

use App\Mail\TemplateMail;
use App\Models\Award;
use App\Models\Edition;
use App\Models\EntryResult;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * After publishing: every entrant gets their personal results (one email with
 * all their entries), winners also get a congratulation asking for payment
 * details. Each result is marked notified_at, so a retried job never mails
 * anyone twice. The mail rate limiter paces the actual sending.
 */
class SendResultEmails implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Edition $edition)
    {
        $this->onQueue('mail');
    }

    public function handle(): void
    {
        $edition = $this->edition;

        if (! $edition->resultsArePublished()) {
            return; // never before the embargo lifts
        }

        $showScores = $edition->settings->showScoresInResults;

        EntryResult::query()->where('edition_id', $edition->id)->whereNull('notified_at')
            ->with(['entry.user', 'entry.category', 'entry.awards.prize', 'entry.awards.payout'])
            ->get()
            ->groupBy(fn (EntryResult $result) => $result->entry->user_id)
            ->each(function (Collection $results) use ($edition, $showScores) {
                /** @var User $user */
                $user = $results->first()->entry->user;

                if ($user->anonymized_at === null) {
                    $this->mail($user, $edition, $results, $showScores);
                }

                EntryResult::query()->whereIn('id', $results->pluck('id'))->update(['notified_at' => now()]);
            });
    }

    /**
     * @param  Collection<int, EntryResult>  $results
     */
    private function mail(User $user, Edition $edition, Collection $results, bool $showScores): void
    {
        $lines = $results->sortByDesc(fn (EntryResult $r) => $r->stage->ordinal())->map(function (EntryResult $result) use ($showScores) {
            $entry = $result->entry;
            $line = '“'.($entry->title ?: __('Untitled')).'” ('.$entry->category->name.') — '.__($result->stage->label());

            if ($entry->awards->isNotEmpty()) {
                $line .= ': '.$entry->awards->map(fn (Award $award) => $award->title())->implode(', ');
            }

            if ($showScores && $result->score !== null) {
                $line .= ' · '.__('score :score', ['score' => rtrim(rtrim(number_format((float) $result->score, 2), '0'), '.')]);
            }

            return $line;
        })->values()->all();

        Mail::to($user)->queue(new TemplateMail('results.published', [
            'name' => $user->name,
            'edition_name' => $edition->name,
            'entries' => $lines,
            'results_url' => route('account.results'),
        ]));

        $awards = $results->flatMap(fn (EntryResult $r) => $r->entry->awards);

        if ($awards->isNotEmpty()) {
            $cash = $awards->first(fn (Award $award) => $award->payout !== null);
            $lines = $results->flatMap(fn (EntryResult $r) => $r->entry->awards->map(
                fn (Award $a) => $a->title().' — “'.($r->entry->title ?: __('Untitled')).'”'
            ));

            Mail::to($user)->queue(new TemplateMail('results.winner', [
                'name' => $user->name,
                'edition_name' => $edition->name,
                'awards' => $lines->values()->all(),
                'payout_url' => $cash !== null ? route('account.payouts.show', $cash->payout) : route('account.results'),
            ]));
        }
    }
}
