<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One day of an edition's figures for one dimension value (Phase 23). Written only by
 * App\Services\Analytics\StatsBuilder; read by the analytics dashboard and exports.
 *
 * @property Carbon $date
 */
class DailyEditionStat extends Model
{
    public const DIMENSIONS = ['total', 'country', 'category', 'coupon', 'gateway', 'source', 'campaign'];

    public const METRICS = ['registrations', 'visitors', 'entries_created', 'entries_paid', 'orders', 'revenue', 'discount', 'refunds', 'refunded'];

    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return array_fill_keys(self::METRICS, 'integer') + ['date' => 'date'];
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }
}
