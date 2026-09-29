<?php

namespace App\Jobs;

use App\Models\Edition;
use App\Models\EntryResult;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * After publishing: one GenerateCertificate job per entry that earns one
 * (shortlist and up; participation only when the edition issues those).
 */
class IssueCertificates implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Edition $edition)
    {
        //
    }

    public function handle(): void
    {
        if (! $this->edition->resultsArePublished()) {
            return;
        }

        $participation = $this->edition->settings->participationCertificates;

        EntryResult::query()->where('edition_id', $this->edition->id)->select(['id', 'entry_id', 'stage'])
            ->lazyById(500)
            ->each(function (EntryResult $result) use ($participation) {
                if ($type = $result->stage->certificate($participation)) {
                    GenerateCertificate::dispatch($result->entry_id, $type);
                }
            });
    }
}
