<?php

namespace App\Models;

use App\Enums\SponsorPlacement;
use App\Services\Sponsors\SponsorDirectory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A sponsor in an edition: tier, where it is shown, visibility and order.
 *
 * @property list<string>|null $placements
 */
class EditionSponsor extends Pivot
{
    protected $table = 'edition_sponsor';

    public $incrementing = true;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        $forget = fn (self $assignment) => SponsorDirectory::forget((int) $assignment->edition_id);
        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['placements' => 'array', 'is_visible' => 'boolean', 'sort_order' => 'integer'];
    }

    /**
     * @return BelongsTo<Sponsor, $this>
     */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * @return BelongsTo<SponsorTier, $this>
     */
    public function tier(): BelongsTo
    {
        return $this->belongsTo(SponsorTier::class, 'tier_id');
    }

    public function shows(SponsorPlacement $placement): bool
    {
        return $placement === SponsorPlacement::SponsorsPage || in_array($placement->value, (array) $this->placements, true);
    }
}
