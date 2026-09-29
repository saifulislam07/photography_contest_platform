<?php

namespace App\Actions\Appeals;

use App\Actions\Moderation\ModerateEntry;
use App\Enums\AppealStatus;
use App\Enums\EntryStatus;
use App\Enums\ModerationAction;
use App\Mail\TemplateMail;
use App\Models\Appeal;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Decides an appeal. Upheld: the entry is restored (it does not re-enter
 * rounds that are already running — the admin rebuilds draft rounds).
 * Rejected: the disqualification stands. The entrant is emailed either way.
 */
class DecideAppeal
{
    public function __construct(private readonly ModerateEntry $moderate)
    {
        //
    }

    /**
     * @throws ValidationException
     */
    public function handle(Appeal $appeal, bool $upheld, string $decision, User $actor): Appeal
    {
        if ($appeal->status !== AppealStatus::Pending) {
            throw ValidationException::withMessages(['decision' => __('This appeal was already decided.')]);
        }

        if (trim($decision) === '') {
            throw ValidationException::withMessages(['decision' => __('Explain the decision — it is sent to the entrant.')]);
        }

        DB::transaction(function () use ($appeal, $upheld, $decision, $actor) {
            $appeal->update([
                'status' => $upheld ? AppealStatus::Upheld : AppealStatus::Rejected,
                'decision' => trim($decision),
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);

            if ($upheld && $appeal->entry->status === EntryStatus::Disqualified) {
                $this->moderate->handle($appeal->entry, ModerationAction::Restore, $actor, 'Appeal upheld: '.trim($decision));
            }
        });

        $appeal->loadMissing('entry.user');

        Mail::to($appeal->entry->user)->queue(new TemplateMail('appeal.decided', [
            'name' => $appeal->entry->user->name,
            'entry_code' => $appeal->entry->code,
            'entry_title' => $appeal->entry->title ?: __('Untitled'),
            'outcome' => $upheld ? __('Your appeal was upheld and the entry is back in the competition.') : __('Your appeal was not upheld; the disqualification stands.'),
            'decision' => trim($decision),
        ]));

        return $appeal;
    }
}
