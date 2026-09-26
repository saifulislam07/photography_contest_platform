<?php

namespace App\Actions\Editions;

use App\Enums\EditionPhase;
use App\Models\Edition;
use App\Models\EditionPhaseWindow;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates next year's draft edition from an existing one: settings are copied
 * and phase windows shifted by one year, keeping the same local wall-clock time
 * in the edition's timezone (so DST differences don't drift the times).
 */
class CloneEdition
{
    public function handle(Edition $source): Edition
    {
        $year = $source->year + 1;

        if (Edition::withTrashed()->where('year', $year)->exists()) {
            throw ValidationException::withMessages(['year' => "An edition for {$year} already exists."]);
        }

        $source->loadMissing('phaseWindows');

        $clone = DB::transaction(function () use ($source, $year) {
            $clone = new Edition([
                'name' => $this->nameFor($source, $year),
                'year' => $year,
                'timezone' => $source->timezone,
                'default_currency' => $source->default_currency,
                'settings' => $source->settings,
            ]);
            $clone->forceFill(['is_active' => false, 'current_phase' => EditionPhase::Draft])->save();

            foreach ($source->phaseWindows as $window) {
                /** @var EditionPhaseWindow $window */
                $clone->phaseWindows()->create([
                    'phase' => $window->phase,
                    'starts_at' => $source->toLocal($window->starts_at)->addYearNoOverflow()->utc(),
                ]);
            }

            $this->copyRelatedRecords($source, $clone);

            return $clone;
        });

        activity('editions')
            ->performedOn($clone)
            ->event('cloned')
            ->withProperties(['source_id' => $source->id, 'source_year' => $source->year])
            ->log("Cloned from {$source->name}");

        return $clone;
    }

    /**
     * EXTENSION POINT: each later phase copies its own per-edition data here.
     *  - Phase 4: categories and prizes
     *  - Phase 10: fee tiers (not coupons)
     *  - Phase 19: sponsor tiers and sponsor assignments (optional)
     */
    protected function copyRelatedRecords(Edition $source, Edition $clone): void
    {
        //
    }

    private function nameFor(Edition $source, int $year): string
    {
        $name = str_replace((string) $source->year, (string) $year, $source->name);

        return $name === $source->name ? "{$source->name} {$year}" : $name;
    }
}
