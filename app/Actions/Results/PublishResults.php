<?php

namespace App\Actions\Results;

use App\Actions\Editions\SyncEditionPhase;
use App\Enums\EditionPhase;
use App\Events\ResultsPublished;
use App\Models\Award;
use App\Models\Edition;
use App\Models\PrizePayout;
use App\Models\User;
use App\Services\Results\ResultsChecklist;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Lifts the embargo: checks the checklist, computes the final results, opens
 * payouts for cash prizes, switches the edition to the results phase and fires
 * ResultsPublished (emails + certificates follow on the queue).
 */
class PublishResults
{
    public function __construct(
        private readonly ResultsChecklist $checklist,
        private readonly ComputeResults $compute,
        private readonly SyncEditionPhase $syncPhase,
    ) {
        //
    }

    /**
     * @param  User|null  $actor  null when the scheduler publishes
     *
     * @throws ValidationException
     */
    public function handle(Edition $edition, ?User $actor): Edition
    {
        if ($edition->resultsArePublished()) {
            throw ValidationException::withMessages(['publish' => __('The results are already published.')]);
        }

        $failing = collect($this->checklist->check($edition))->filter(fn (array $item) => $item['blocking'] && ! $item['ok']);

        if ($failing->isNotEmpty()) {
            throw ValidationException::withMessages(['publish' => __('Not ready to publish: :items', ['items' => $failing->pluck('label')->implode('; ')])]);
        }

        DB::transaction(function () use ($edition, $actor) {
            $this->compute->handle($edition);

            // A payout per cash prize, waiting for the winner's details.
            Award::query()->where('edition_id', $edition->id)->with(['prize', 'entry'])->get()
                ->filter(fn (Award $award) => (int) $award->prize->cash_amount > 0)
                ->each(fn (Award $award) => PrizePayout::query()->firstOrCreate(['award_id' => $award->id], [
                    'user_id' => $award->entry->user_id,
                    'amount' => (int) $award->prize->cash_amount,
                    'currency' => $award->prize->currency ?: $edition->default_currency,
                ]));

            $edition->forceFill([
                'results_published_at' => now(),
                'results_published_by' => $actor?->id,
                'results_publish_at' => null,
            ])->save();

            // Move into the results phase now (unless the edition is already there or later).
            if ($edition->current_phase->ordinal() < EditionPhase::Results->ordinal()) {
                $edition->forceFill(['forced_phase' => null, 'forced_by' => null, 'forced_at' => null, 'forced_reason' => null])->save();
                $edition->phaseWindows()->updateOrCreate(['phase' => EditionPhase::Results], ['starts_at' => now()]);
                $this->syncPhase->handle($edition);
            }

            activity('results')->causedBy($actor)->performedOn($edition)->event('results_published')
                ->withProperties(['scheduled' => $actor === null])
                ->log("Results of {$edition->name} published");
        });

        ResultsPublished::dispatch($edition);

        return $edition;
    }
}
