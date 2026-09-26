<?php

namespace App\Models;

use App\Enums\EditionPhase;
use App\Services\CurrentEdition;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The start of one phase of an edition. A phase lasts until the next window starts.
 *
 * @property EditionPhase $phase
 * @property Carbon $starts_at UTC
 */
#[Fillable(['phase', 'starts_at'])]
class EditionPhaseWindow extends Model
{
    protected $table = 'edition_phases';

    protected static function booted(): void
    {
        $forget = fn () => app(CurrentEdition::class)->forget();

        static::saved($forget);
        static::deleted($forget);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'phase' => EditionPhase::class,
            'starts_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }
}
