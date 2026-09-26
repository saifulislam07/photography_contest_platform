<?php

namespace App\Actions\Editions;

use App\Enums\EditionPhase;
use App\Models\Edition;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Replaces an edition's phase timeline.
 *
 * Input is keyed by phase value with a local date-time in the EDITION's timezone
 * (e.g. ['early_bird' => '2027-01-01 00:00']); empty values skip that phase.
 * Scheduled phases must follow enum order with strictly increasing dates.
 * Dates are stored in UTC.
 */
class SaveEditionPhaseWindows
{
    public function __construct(private readonly SyncEditionPhase $syncPhase)
    {
        //
    }

    /**
     * @param  array<string, string|null>  $localStarts
     *
     * @throws ValidationException
     */
    public function handle(Edition $edition, array $localStarts): void
    {
        $windows = $this->validate($edition, $localStarts);

        DB::transaction(function () use ($edition, $windows) {
            $edition->phaseWindows()->delete();

            foreach ($windows as $phase => $startsAt) {
                $edition->phaseWindows()->create(['phase' => $phase, 'starts_at' => $startsAt]);
            }
        });

        activity('editions')
            ->performedOn($edition)
            ->event('timeline_updated')
            ->withProperties(['windows' => array_map(fn (CarbonImmutable $at) => $at->toIso8601ZuluString(), $windows)])
            ->log('Phase timeline updated');

        $this->syncPhase->handle($edition->refresh());
    }

    /**
     * @param  array<string, string|null>  $localStarts
     * @return array<string, CarbonImmutable> phase value => UTC start, in phase order
     */
    private function validate(Edition $edition, array $localStarts): array
    {
        $errors = [];
        $windows = [];
        $previous = null;

        foreach (array_keys($localStarts) as $key) {
            $phase = EditionPhase::tryFrom((string) $key);

            if ($phase === null || $phase === EditionPhase::Draft) {
                $errors["phases.{$key}"] = 'This phase cannot be scheduled.';
            }
        }

        foreach (EditionPhase::schedulable() as $phase) {
            $value = trim((string) ($localStarts[$phase->value] ?? ''));

            if ($value === '') {
                continue;
            }

            try {
                $startsAt = CarbonImmutable::parse($value, $edition->timezone)->utc();
            } catch (Throwable) {
                $errors["phases.{$phase->value}"] = 'Enter a valid date and time.';

                continue;
            }

            if ($previous !== null && $startsAt->lessThanOrEqualTo($previous[1])) {
                $errors["phases.{$phase->value}"] = "{$phase->label()} must start after {$previous[0]->label()}.";

                continue;
            }

            $windows[$phase->value] = $startsAt;
            $previous = [$phase, $startsAt];
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $windows;
    }
}
