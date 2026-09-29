<?php

namespace App\Models;

use App\Services\Sponsors\SponsorDirectory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/**
 * A sponsorship level of an edition (Title, Gold, Silver, Partner, Media partner…).
 * Rank 1 is the top tier.
 */
#[Fillable(['name', 'rank', 'benefits'])]
class SponsorTier extends Model
{
    use HasTranslations;

    /** @var list<string> */
    public array $translatable = ['benefits'];

    protected static function booted(): void
    {
        $forget = fn (self $tier) => SponsorDirectory::forget((int) $tier->edition_id);
        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['rank' => 'integer'];
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * @return HasMany<EditionSponsor, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(EditionSponsor::class, 'tier_id');
    }
}
