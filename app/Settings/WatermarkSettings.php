<?php

namespace App\Settings;

use Illuminate\Support\Facades\Storage;
use Spatie\LaravelSettings\Settings;

/**
 * Watermark applied to the public (1600 px) derivative of every upload.
 */
class WatermarkSettings extends Settings
{
    /** Path on the public disk (PNG with transparency); null = no watermark. */
    public ?string $image;

    /** One of POSITIONS. */
    public string $position;

    /** 0–100. */
    public int $opacity;

    /** Watermark width as a percentage of the image width (5–60). */
    public int $scale;

    public const POSITIONS = [
        'top-left' => 'Top left',
        'top-right' => 'Top right',
        'bottom-left' => 'Bottom left',
        'bottom-right' => 'Bottom right',
        'center' => 'Centre',
    ];

    public static function group(): string
    {
        return 'watermark';
    }

    public function imageUrl(): ?string
    {
        return $this->image ? Storage::disk('public')->url($this->image) : null;
    }
}
