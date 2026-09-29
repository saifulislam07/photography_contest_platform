<?php

namespace App\Models;

use App\Models\Concerns\SanitizesHtmlTranslations;
use App\Services\Sponsors\SponsorDirectory;
use Database\Factories\SponsorFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;
use Spatie\Translatable\HasTranslations;

/**
 * A sponsor (across editions). Logos: `logo` for light backgrounds and an
 * optional `logo_dark` for dark ones (SVG, PNG or WebP).
 */
#[Fillable(['name', 'website', 'description', 'contact_name', 'contact_email'])]
class Sponsor extends Model implements HasMedia
{
    /** @use HasFactory<SponsorFactory> */
    use HasFactory, HasSlug, HasTranslations, InteractsWithMedia, LogsActivity, SanitizesHtmlTranslations;

    public const LOGO = 'logo';

    public const LOGO_DARK = 'logo_dark';

    /** @var list<string> */
    public array $translatable = ['description'];

    protected static function booted(): void
    {
        $forget = fn (self $sponsor) => EditionSponsor::query()->where('sponsor_id', $sponsor->id)->pluck('edition_id')
            ->each(fn ($editionId) => SponsorDirectory::forget((int) $editionId));
        static::saved($forget);
        static::deleting($forget);
    }

    protected function sanitizedHtmlAttributes(): array
    {
        return ['description'];
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()->generateSlugsFrom('name')->saveSlugsTo('slug')->doNotGenerateSlugsOnUpdate();
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('sponsors')->logOnly(['name', 'website', 'contact_email'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function registerMediaCollections(): void
    {
        foreach ([self::LOGO, self::LOGO_DARK] as $collection) {
            $this->addMediaCollection($collection)->singleFile()
                ->acceptsMimeTypes(['image/svg+xml', 'image/png', 'image/webp', 'image/jpeg']);
        }
    }

    /**
     * @return BelongsToMany<Edition, $this, EditionSponsor, 'assignment'>
     */
    public function editions(): BelongsToMany
    {
        return $this->belongsToMany(Edition::class)->using(EditionSponsor::class)->as('assignment')
            ->withPivot(['id', 'tier_id', 'placements', 'is_visible', 'sort_order'])->withTimestamps();
    }

    /**
     * @return HasMany<Prize, $this>
     */
    public function prizes(): HasMany
    {
        return $this->hasMany(Prize::class);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function viewers(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function logoUrl(bool $dark = false): ?string
    {
        $url = $dark ? ($this->getFirstMediaUrl(self::LOGO_DARK) ?: $this->getFirstMediaUrl(self::LOGO)) : $this->getFirstMediaUrl(self::LOGO);

        return $url !== '' ? $url : null;
    }
}
