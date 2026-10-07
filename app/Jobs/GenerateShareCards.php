<?php

namespace App\Jobs;

use App\Models\Entry;
use App\Models\ShareCard;
use App\Services\Marketing\ShareCardRenderer;
use App\Services\Marketing\ShareCards;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * Brings an entry's share cards up to date (Phase 24): draws the ones it may have and
 * does not have yet (both formats), and removes any it may no longer have (e.g. after
 * a disqualification). The rules — including the results embargo — are checked here,
 * when the job runs, not when it was queued.
 */
class GenerateShareCards implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 600;

    public function __construct(public readonly Entry $entry)
    {
        $this->onQueue('media');
    }

    public function uniqueId(): string
    {
        return (string) $this->entry->id;
    }

    public function handle(ShareCards $cards, ShareCardRenderer $renderer): void
    {
        $entry = $this->entry->fresh(['edition', 'category', 'result', 'images']);

        if ($entry === null) {
            return;
        }

        $allowed = $cards->allowed($entry);

        ShareCard::query()->where('entry_id', $entry->id)->get()
            ->reject(fn (ShareCard $card) => in_array($card->type, $allowed, true))
            ->each(fn (ShareCard $card) => $cards->delete($card));

        if ($allowed === [] || ($photo = $cards->photo($entry)) === null) {
            return;
        }

        foreach ($allowed as $type) {
            foreach (array_keys(ShareCard::FORMATS) as $format) {
                if (ShareCard::query()->where(['entry_id' => $entry->id, 'type' => $type->value, 'format' => $format])->exists()) {
                    continue;
                }

                $path = ShareCards::path($entry, $type, $format);
                Storage::disk('public')->put($path, $renderer->render($format, $photo, $cards->text($entry, $type)));
                ShareCard::query()->create(['entry_id' => $entry->id, 'type' => $type, 'format' => $format, 'path' => $path]);
            }
        }
    }
}
