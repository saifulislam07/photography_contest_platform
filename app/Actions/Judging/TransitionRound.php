<?php

namespace App\Actions\Judging;

use App\Enums\RoundStatus;
use App\Mail\TemplateMail;
use App\Models\Judge;
use App\Models\JudgingRound;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Moves a round through draft → open → closed → finalized (closed rounds may
 * reopen). Opening needs assignments and emails every judge who has entries
 * in the round (only the first time it opens).
 */
class TransitionRound
{
    /**
     * @throws ValidationException
     */
    public function handle(JudgingRound $round, RoundStatus $to, ?User $actor): JudgingRound
    {
        $from = $round->status;

        if (! $from->canTransitionTo($to)) {
            throw ValidationException::withMessages(['status' => __('A :from round cannot become :to.', ['from' => $from->value, 'to' => $to->value])]);
        }

        if ($to === RoundStatus::Open && ! $round->assignments()->exists()) {
            throw ValidationException::withMessages(['status' => __('Generate the assignments before opening the round.')]);
        }

        $round->forceFill([
            'status' => $to,
            'opens_at' => $to === RoundStatus::Open ? ($round->opens_at ?? now()) : $round->opens_at,
        ])->save();

        activity('judging')->causedBy($actor)->performedOn($round)->event('round_'.$to->value)
            ->withProperties(['from' => $from->value, 'to' => $to->value])
            ->log("Round {$round->name} {$to->value}");

        if ($to === RoundStatus::Open && $from === RoundStatus::Draft) {
            $this->notifyJudges($round);
        }

        return $round;
    }

    private function notifyJudges(JudgingRound $round): void
    {
        $counts = $round->assignments()->selectRaw('judge_id, count(*) as aggregate')->groupBy('judge_id')->pluck('aggregate', 'judge_id');
        $round->loadMissing(['edition', 'category']);

        Judge::query()->whereIn('id', $counts->keys())->with('user')->get()->each(function (Judge $judge) use ($round, $counts) {
            Mail::to($judge->user)->queue(new TemplateMail('judging.round_opened', [
                'name' => $judge->user->name,
                'round_name' => $round->name,
                'edition_name' => $round->edition->name,
                'category' => $round->scopeLabel(),
                'entry_count' => (int) $counts[$judge->id],
                'closes_at' => $round->closes_at ? $round->edition->toLocal($round->closes_at)->format('j F Y, H:i').' ('.$round->edition->timezone.')' : __('no fixed deadline'),
                'judging_url' => route('judge.dashboard'),
            ]));
        });
    }
}
