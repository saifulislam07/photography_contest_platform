<?php

namespace App\Jobs;

use App\Models\Edition;
use App\Models\Entry;
use App\Models\EntryImage;
use App\Services\Gallery\GalleryCache;
use App\Services\Gallery\ShowcaseImages;
use App\Services\Gallery\WinnersGallery;
use App\Settings\GallerySettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Makes the winners gallery images (and award winners' press downloads) of a published
 * edition (Phase 21). Runs after publishing and after the gallery settings change;
 * images already in the wanted form are skipped unless forced.
 */
class BuildShowcase implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public function __construct(public readonly Edition $edition, public readonly bool $force = false)
    {
        $this->onQueue('media');
    }

    public function handle(WinnersGallery $gallery, ShowcaseImages $images, GallerySettings $settings, GalleryCache $cache): void
    {
        if (! $this->edition->resultsArePublished()) {
            return;
        }

        // Press images come from the originals, which can be large.
        ini_set('memory_limit', (string) config('uploads.processing.memory_limit'));

        $gallery->galleryEntries($this->edition)->each(function (Entry $entry) use ($images, $settings) {
            $isWinner = $entry->awards->isNotEmpty();
            $watermarked = ! ($isWinner && $settings->winners_unwatermarked);

            $entry->images->each(function (EntryImage $image) use ($images, $isWinner, $watermarked) {
                $upload = $image->upload;
                $current = $images->isBuilt($upload, $watermarked) && (! $isWinner || $images->hasPressImage($upload));

                if ($this->force || ! $current) {
                    $images->build($upload, $watermarked, $isWinner);
                }
            });
        });

        $cache->flush();
    }
}
