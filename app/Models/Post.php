<?php

namespace App\Models;

use App\Models\Concerns\SanitizesHtmlTranslations;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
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
 * Blog / news post. Draft while published_at is null, scheduled while it is in the future.
 *
 * @property Carbon|null $published_at
 * @property list<string>|null $tags
 */
#[Fillable(['title', 'slug', 'excerpt', 'body', 'published_at', 'meta_title', 'meta_description', 'tags'])]
class Post extends Model implements HasMedia
{
    /** @use HasFactory<PostFactory> */
    use HasFactory, HasSlug, HasTranslations, InteractsWithMedia, LogsActivity, SanitizesHtmlTranslations;

    public const COVER = 'cover';

    /** Posts with this tag are press releases (the press page lists them, Phase 21). */
    public const PRESS_TAG = 'press';

    /** @var list<string> */
    public array $translatable = ['title', 'excerpt', 'body', 'meta_title', 'meta_description'];

    protected static function booted(): void
    {
        // Excerpts are plain text.
        static::saving(function (Post $post) {
            if ($post->isDirty('excerpt')) {
                $post->setTranslations('excerpt', array_filter(array_map(
                    fn ($text) => is_string($text) ? trim(strip_tags($text)) : null,
                    $post->getTranslations('excerpt'),
                )));
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['published_at' => 'datetime', 'tags' => 'array'];
    }

    protected function sanitizedHtmlAttributes(): array
    {
        return ['body'];
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(fn (Post $post) => $post->getTranslation('title', config('app.fallback_locale')))
            ->saveSlugsTo('slug')
            ->preventOverwrite()
            ->doNotGenerateSlugsOnUpdate();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('cms')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COVER)->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('card')->fit(Fit::Crop, 800, 450)->format('webp');
        $this->addMediaConversion('og')->fit(Fit::Crop, 1200, 630)->format('jpg');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    /**
     * Published and not scheduled for the future.
     *
     * @param  Builder<self>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeTagged(Builder $query, string $tag): void
    {
        $query->whereJsonContains('tags', $tag);
    }

    public function isPublished(): bool
    {
        return $this->published_at !== null && $this->published_at->lessThanOrEqualTo(now());
    }

    public function status(): string
    {
        return match (true) {
            $this->published_at === null => 'Draft',
            $this->published_at->isFuture() => 'Scheduled',
            default => 'Published',
        };
    }
}
