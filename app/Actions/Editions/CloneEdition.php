<?php

namespace App\Actions\Editions;

use App\Enums\EditionPhase;
use App\Models\Category;
use App\Models\Edition;
use App\Models\EditionPhaseWindow;
use App\Models\EditionSponsor;
use App\Models\Prize;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates next year's draft edition from an existing one: settings are copied
 * and phase windows shifted by one year, keeping the same local wall-clock time
 * in the edition's timezone (so DST differences don't drift the times).
 * Categories (with cover images) and prizes are copied too.
 */
class CloneEdition
{
    public function handle(Edition $source, bool $withSponsors = false): Edition
    {
        $year = $source->year + 1;

        if (Edition::withTrashed()->where('year', $year)->exists()) {
            throw ValidationException::withMessages(['year' => "An edition for {$year} already exists."]);
        }

        $source->loadMissing('phaseWindows');

        $clone = DB::transaction(function () use ($source, $year, $withSponsors) {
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

            $this->copyRelatedRecords($source, $clone, $withSponsors);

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
     *  - Phase 4: categories and prizes (done)
     *  - Phase 10: fee tiers (done; coupons are never copied)
     *  - Phase 19: sponsor tiers and sponsor assignments (optional; done)
     */
    protected function copyRelatedRecords(Edition $source, Edition $clone, bool $withSponsors = false): void
    {
        $categoryMap = $this->copyCategories($source, $clone);
        $this->copyPrizes($source, $clone, $categoryMap);
        $this->copyFeeTiers($source, $clone, $categoryMap);

        if ($withSponsors) {
            $this->copySponsors($source, $clone);
        }
    }

    /**
     * Tiers and assignments; the copies start hidden so nothing shows before staff confirm the new deals.
     */
    private function copySponsors(Edition $source, Edition $clone): void
    {
        $tierMap = [];

        foreach ($source->sponsorTiers()->get() as $tier) {
            $copy = $tier->replicate(['edition_id']);
            $copy->edition_id = $clone->id;
            $copy->save();
            $tierMap[$tier->id] = $copy->id;
        }

        foreach ($source->sponsorAssignments()->get() as $assignment) {
            EditionSponsor::query()->create([
                'edition_id' => $clone->id,
                'sponsor_id' => $assignment->sponsor_id,
                'tier_id' => $assignment->tier_id === null ? null : ($tierMap[$assignment->tier_id] ?? null),
                'placements' => $assignment->placements,
                'is_visible' => false,
                'sort_order' => $assignment->sort_order,
            ]);
        }
    }

    /**
     * @param  array<int, int>  $categoryMap
     */
    private function copyFeeTiers(Edition $source, Edition $clone, array $categoryMap): void
    {
        foreach ($source->feeTiers()->get() as $tier) {
            $copy = $tier->replicate(['edition_id', 'category_id']);
            $copy->edition_id = $clone->id;
            $copy->category_id = $tier->category_id === null ? null : ($categoryMap[$tier->category_id] ?? null);
            $copy->save();
        }
    }

    /**
     * @return array<int, int> source category id => cloned category id
     */
    private function copyCategories(Edition $source, Edition $clone): array
    {
        $map = [];

        foreach ($source->categories()->with('media')->get() as $category) {
            /** @var Category $category */
            $copy = $category->replicate(['edition_id', 'slug']);
            $copy->edition_id = $clone->id;
            $copy->slug = $category->slug; // same slug, new edition scope
            $copy->save();

            $category->getFirstMedia(Category::COVER)?->copy($copy, Category::COVER);

            $map[$category->id] = $copy->id;
        }

        return $map;
    }

    /**
     * @param  array<int, int>  $categoryMap
     */
    private function copyPrizes(Edition $source, Edition $clone, array $categoryMap): void
    {
        foreach ($source->prizes()->get() as $prize) {
            /** @var Prize $prize */
            $copy = $prize->replicate(['edition_id', 'category_id']);
            $copy->edition_id = $clone->id;
            $copy->category_id = $prize->category_id === null ? null : $categoryMap[$prize->category_id];
            $copy->save();
        }
    }

    private function nameFor(Edition $source, int $year): string
    {
        $name = str_replace((string) $source->year, (string) $year, $source->name);

        return $name === $source->name ? "{$source->name} {$year}" : $name;
    }
}
