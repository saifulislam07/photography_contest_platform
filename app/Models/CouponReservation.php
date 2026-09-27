<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A coupon use held for a pending checkout until expires_at.
 *
 * @property Carbon $expires_at
 */
#[Fillable(['coupon_id', 'user_id', 'cart_id', 'expires_at'])]
class CouponReservation extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActiveAt(Builder $query, \DateTimeInterface $at): void
    {
        $query->where('expires_at', '>', $at);
    }

    /**
     * @return BelongsTo<Coupon, $this>
     */
    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }
}
