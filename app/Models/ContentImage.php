<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Holder for an image inserted through the rich text editor, so it lives in
 * medialibrary even before the page/post it belongs to is saved.
 */
class ContentImage extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const COLLECTION = 'image';

    protected $fillable = ['uploaded_by'];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COLLECTION)->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp', 'image/gif']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        // Generated immediately so the editor can show the resized image right away.
        $this->addMediaConversion('content')->nonQueued()->fit(Fit::Max, 1600, 1600);
    }
}
