<?php

namespace App\Jobs;

use App\Models\EntryImage;
use App\Models\PublicVotingEntry;
use App\Models\PublicVotingRound;
use App\Services\Gallery\GalleryCache;
use App\Services\Gallery\ShowcaseImages;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * The responsive WebP images of a People's Choice pool (watermarked — the vote runs
 * before or beside the results). Images the winners gallery already built are kept.
 * Until this runs, the pages use the watermarked public derivative.
 */
class BuildVotingImages implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public function __construct(public readonly PublicVotingRound $round)
    {
        $this->onQueue('media');
    }

    public function handle(ShowcaseImages $images, GalleryCache $cache): void
    {
        PublicVotingEntry::query()->where('round_id', $this->round->id)->with('entry.images.upload')
            ->each(function (PublicVotingEntry $poolEntry) use ($images) {
                $poolEntry->entry->images->each(function (EntryImage $image) use ($images) {
                    if (($image->upload->meta['showcase'] ?? null) === null) {
                        $images->build($image->upload, true, false);
                    }
                });
            });

        $cache->flush();
    }
}
