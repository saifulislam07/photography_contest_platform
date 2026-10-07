<?php

namespace App\Listeners;

use App\Enums\EntryStatus;
use App\Enums\ResultStage;
use App\Events\ResultsPublished;
use App\Jobs\GenerateShareCards;
use App\Models\Entry;
use Illuminate\Events\Dispatcher;

/**
 * Result share cards (Phase 24) once an edition's results are published — never earlier;
 * GenerateShareCards checks the embargo again when it runs. "I entered" cards are drawn
 * the first time the photographer opens Share cards (Account\MarketingController), so
 * paying for entries never waits on image work.
 */
class QueueShareCards
{
    public function onResultsPublished(ResultsPublished $event): void
    {
        $stages = array_map(fn (ResultStage $s) => $s->value, array_filter(ResultStage::cases(), fn (ResultStage $s) => $s->atLeast(ResultStage::Shortlisted)));

        Entry::query()->where('edition_id', $event->edition->id)->where('status', EntryStatus::Submitted)
            ->where(fn ($q) => $q->whereHas('result', fn ($q) => $q->whereIn('stage', $stages))->orWhereHas('awards'))
            ->lazyById(200)
            ->each(fn (Entry $entry) => GenerateShareCards::dispatch($entry));
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            ResultsPublished::class => 'onResultsPublished',
        ];
    }
}
