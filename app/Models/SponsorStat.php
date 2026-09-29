<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Daily exposure of a sponsor per placement: counts only, no visitor data.
 *
 * @property Carbon $date
 */
#[Fillable(['sponsor_id', 'edition_id', 'date', 'placement', 'impressions', 'clicks'])]
class SponsorStat extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['date' => 'date', 'impressions' => 'integer', 'clicks' => 'integer'];
    }

    /**
     * @return BelongsTo<Sponsor, $this>
     */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }
}
