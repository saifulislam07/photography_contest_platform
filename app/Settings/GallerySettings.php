<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

/**
 * Winners gallery and press downloads (Phase 21), Admin → Settings → Gallery & press.
 */
class GallerySettings extends Settings
{
    /** Award-winning images are shown without the watermark, at the larger size. */
    public bool $winners_unwatermarked;

    /** Finalists without an award appear in the gallery (with the watermark). */
    public bool $show_finalists;

    /** Days an approved journalist's access link stays valid. */
    public int $press_access_days;

    /** Minutes a single download link works. */
    public int $press_link_minutes;

    public static function group(): string
    {
        return 'gallery';
    }
}
