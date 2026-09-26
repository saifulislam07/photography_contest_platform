<?php

namespace App\Models;

use App\Data\CategoryUploadRules;
use App\Enums\CategoryType;
use App\Enums\ColorMode;
use App\Services\HtmlSanitizer;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;
use Spatie\Translatable\HasTranslations;

/**
 * A competition category within an edition, with its technical upload rules.
 *
 * @property CategoryType $type
 * @property ColorMode $color_mode
 * @property list<string> $allowed_mimes
 */
#[Fillable([
    'name', 'type', 'description', 'rules', 'max_entries_per_user', 'series_min_images', 'series_max_images',
    'allowed_mimes', 'min_long_edge_px', 'max_long_edge_px', 'max_file_mb', 'color_mode', 'allows_ai_assisted',
    'is_youth', 'sort_order', 'is_active',
])]
class Category extends Model implements HasMedia
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory, HasSlug, HasTranslations, InteractsWithMedia, LogsActivity;

    public const COVER = 'cover';

    /** @var list<string> */
    public array $translatable = ['name', 'description', 'rules'];

    /** @var list<string> Translatable HTML attributes, sanitized on every save. */
    public const HTML_ATTRIBUTES = ['description', 'rules'];

    protected static function booted(): void
    {
        static::saving(function (Category $category) {
            $sanitizer = app(HtmlSanitizer::class);

            foreach (self::HTML_ATTRIBUTES as $attribute) {
                if ($category->isDirty($attribute)) {
                    $category->setTranslations($attribute, array_filter(array_map(
                        fn ($html) => $sanitizer->sanitize(is_string($html) ? $html : null),
                        $category->getTranslations($attribute),
                    )));
                }
            }

            if ($category->type === CategoryType::Single) {
                $category->series_min_images = null;
                $category->series_max_images = null;
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => CategoryType::class,
            'color_mode' => ColorMode::class,
            'allowed_mimes' => 'array',
            'max_entries_per_user' => 'integer',
            'series_min_images' => 'integer',
            'series_max_images' => 'integer',
            'min_long_edge_px' => 'integer',
            'max_long_edge_px' => 'integer',
            'max_file_mb' => 'integer',
            'allows_ai_assisted' => 'boolean',
            'is_youth' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(fn (Category $category) => $category->getTranslation('name', config('app.fallback_locale')))
            ->saveSlugsTo('slug')
            ->extraScope(fn (Builder $query) => $query->where('edition_id', $this->edition_id))
            ->preventOverwrite()
            ->doNotGenerateSlugsOnUpdate();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('categories')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COVER)
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('card')->fit(Fit::Crop, 800, 600)->format('webp');
        $this->addMediaConversion('hero')->fit(Fit::Max, 1920, 1080)->format('webp');
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * @return HasMany<Prize, $this>
     */
    public function prizes(): HasMany
    {
        return $this->hasMany(Prize::class)->orderBy('rank')->orderBy('sort_order');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    public function uploadRules(): CategoryUploadRules
    {
        return CategoryUploadRules::fromCategory($this);
    }
}
