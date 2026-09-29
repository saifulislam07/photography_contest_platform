<?php

namespace App\Console\Commands;

use App\Actions\Results\PublishResults;
use App\Models\Edition;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Publishes results whose scheduled moment has come. If the checklist is not
 * complete, the schedule is cleared and logged — staff publish by hand once ready.
 */
#[Signature('results:publish-scheduled')]
#[Description('Publish edition results whose scheduled time has come')]
class PublishScheduledResults extends Command
{
    public function handle(PublishResults $publish): int
    {
        Edition::query()->whereNull('results_published_at')->whereNotNull('results_publish_at')->where('results_publish_at', '<=', now())
            ->get()
            ->each(function (Edition $edition) use ($publish) {
                try {
                    $publish->handle($edition, null);
                    $this->info("Published the results of {$edition->name}.");
                } catch (ValidationException $e) {
                    $reason = collect($e->errors())->flatten()->implode(' ');
                    $edition->forceFill(['results_publish_at' => null])->save();

                    activity('results')->performedOn($edition)->event('scheduled_publish_blocked')
                        ->withProperties(['reason' => $reason])->log("Scheduled publishing of {$edition->name} was blocked");
                    Log::warning("Scheduled results publishing blocked for edition {$edition->id}: {$reason}");
                    $this->warn("Not published ({$edition->name}): {$reason}");
                }
            });

        return self::SUCCESS;
    }
}
