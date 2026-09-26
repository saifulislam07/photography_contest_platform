<?php

namespace App\Models;

use App\Models\Concerns\SanitizesHtmlTranslations;
use Database\Factories\JuryMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Translatable\HasTranslations;

/**
 * Public jury profile of an edition. Not a login — Phase 15 links judge users to these.
 */
#[Fillable(['name', 'country', 'title', 'bio', 'website', 'sort_order', 'is_published'])]
class JuryMember extends Model implements HasMedia
{
    /** @use HasFactory<JuryMemberFactory> */
    use HasFactory, HasTranslations, InteractsWithMedia, LogsActivity, SanitizesHtmlTranslations;

    public const PHOTO = 'photo';

    /** @var list<string> */
    public array $translatable = ['title', 'bio'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['sort_order' => 'integer', 'is_published' => 'boolean'];
    }

    protected function sanitizedHtmlAttributes(): array
    {
        return ['bio'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('jury')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::PHOTO)->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('sm')->fit(Fit::Crop, 400, 400)->format('webp');
        $this->addMediaConversion('lg')->fit(Fit::Crop, 800, 800)->format('webp');
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Public shape for Inertia.
     *
     * @return array<string, mixed>
     */
    public function toPublicArray(): array
    {
        $photo = $this->getFirstMedia(self::PHOTO);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'title' => $this->title,
            'country' => $this->country ? (config('countries')[$this->country] ?? $this->country) : null,
            'bio' => $this->bio,
            'website' => $this->website,
            'photo' => $photo ? [
                'src' => $photo->getUrl('sm'),
                'srcset' => $photo->getUrl('sm').' 400w, '.$photo->getUrl('lg').' 800w',
            ] : null,
        ];
    }
}
