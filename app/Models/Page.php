<?php

namespace App\Models;

use App\Enums\PageTemplate;
use App\Models\Concerns\SanitizesHtmlTranslations;
use App\Services\CmsNavigation;
use Database\Factories\PageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;
use Spatie\Translatable\HasTranslations;

/**
 * A CMS page served at /{slug} (About, Terms, Privacy…).
 *
 * @property PageTemplate $template
 */
#[Fillable([
    'title', 'slug', 'body', 'template', 'meta_title', 'meta_description', 'og_image',
    'is_published', 'show_in_footer', 'sort_order',
])]
class Page extends Model
{
    /** @use HasFactory<PageFactory> */
    use HasFactory, HasSlug, HasTranslations, LogsActivity, SanitizesHtmlTranslations;

    /** @var list<string> */
    public array $translatable = ['title', 'body', 'meta_title', 'meta_description'];

    protected static function booted(): void
    {
        $forget = fn () => app(CmsNavigation::class)->forget();

        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'template' => PageTemplate::class,
            'is_published' => 'boolean',
            'show_in_footer' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    protected function sanitizedHtmlAttributes(): array
    {
        return ['body'];
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom(fn (Page $page) => $page->getTranslation('title', config('app.fallback_locale')))
            ->saveSlugsTo('slug')
            ->preventOverwrite()
            ->doNotGenerateSlugsOnUpdate();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('cms')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopePublished(Builder $query): void
    {
        $query->where('is_published', true);
    }

    public function url(): string
    {
        return url($this->slug);
    }

    public function ogImageUrl(): ?string
    {
        return $this->og_image ? Storage::disk('public')->url($this->og_image) : null;
    }
}
