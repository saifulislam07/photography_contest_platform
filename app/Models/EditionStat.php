<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An edition's figures that cannot be added up from days — distinct users, the
 * registration funnel, returning entrants (Phase 23, App\Services\Analytics\StatsBuilder).
 *
 * @property Carbon|null $season_starts_on
 * @property Carbon|null $deadline_on
 * @property Carbon|null $computed_at
 * @property int $funnel_registered
 * @property int $funnel_verified
 * @property int $funnel_drafted
 * @property int $funnel_carted
 * @property int $funnel_paid
 * @property int $entrants
 * @property int $paying_users
 * @property int $returning_users
 * @property int $entries_paid
 * @property int $entries_submitted
 * @property int $countries
 * @property int $visitors
 */
class EditionStat extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'season_starts_on' => 'date',
            'deadline_on' => 'date',
            'computed_at' => 'datetime',
            ...array_fill_keys(['funnel_registered', 'funnel_verified', 'funnel_drafted', 'funnel_carted', 'funnel_paid', 'entrants',
                'paying_users', 'returning_users', 'entries_paid', 'entries_submitted', 'countries', 'visitors'], 'integer'),
        ];
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    public function averageEntriesPerPayingUser(): ?float
    {
        return $this->paying_users > 0 ? round($this->entries_paid / $this->paying_users, 2) : null;
    }

    /**
     * Share of this edition's paying entrants who also paid in an earlier edition (0–100).
     */
    public function returningRate(): ?float
    {
        return $this->paying_users > 0 ? round($this->returning_users / $this->paying_users * 100, 1) : null;
    }
}
