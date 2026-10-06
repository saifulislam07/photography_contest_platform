<?php

namespace App\Services\Images;

use App\Settings\WatermarkSettings;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Alignment;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageInterface;

/**
 * Places the watermark from Admin → Settings → Watermark on an image (public
 * derivatives, gallery images of finalists). Does nothing when none is set.
 */
class Watermarker
{
    public function __construct(
        private readonly ImageManager $images,
        private readonly WatermarkSettings $watermark,
    ) {
        //
    }

    public function apply(ImageInterface $image): void
    {
        if (! $this->watermark->image || ! Storage::disk('public')->exists($this->watermark->image)) {
            return;
        }

        $mark = $this->images->decodeBinary((string) Storage::disk('public')->get($this->watermark->image));
        $mark->scaleDown((int) round($image->width() * max(5, min(60, $this->watermark->scale)) / 100));

        $margin = (int) round($image->width() * 0.03);

        $image->insert(
            $mark,
            $this->watermark->position === 'center' ? 0 : $margin,
            $this->watermark->position === 'center' ? 0 : $margin,
            Alignment::tryFrom($this->watermark->position) ?? Alignment::BOTTOM_RIGHT,
            max(0, min(100, $this->watermark->opacity)) / 100,
        );
    }
}
