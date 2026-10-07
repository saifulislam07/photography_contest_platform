<?php

namespace App\Models;

use App\Enums\ReferralStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A new account that signed up through someone's referral link (or an ambassador's
 * page). The new account gets a discount coupon; the referrer gets a reward coupon
 * once the new account's first order is paid — unless it looked like a self-referral.
 *
 * @property ReferralStatus $status
 * @property Carbon|null $paid_at
 * @property Carbon|null $rewarded_at
 */
class Referral extends Model
{
    /** Written only by the referral actions. */
    protected $guarded = ['id'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['status' => ReferralStatus::class, 'paid_at' => 'datetime', 'rewarded_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referrer_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function referred(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referred_id');
    }

    /**
     * The edition that was active when the account signed up.
     *
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * @return BelongsTo<Ambassador, $this>
     */
    public function ambassador(): BelongsTo
    {
        return $this->belongsTo(Ambassador::class);
    }

    /**
     * @return BelongsTo<Coupon, $this>
     */
    public function discountCoupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'discount_coupon_id');
    }

    /**
     * @return BelongsTo<Coupon, $this>
     */
    public function rewardCoupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class, 'reward_coupon_id');
    }
}
