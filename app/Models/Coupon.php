<?php

namespace App\Models;

use App\Data\Money;
use App\Enums\CouponAudience;
use App\Enums\CouponType;
use Database\Factories\CouponFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A discount code for one edition. Codes are stored upper-case and matched
 * case-insensitively. Redemptions are counted when an order is paid (Phase 11);
 * reservations hold a use during a pending checkout.
 *
 * @property CouponType $type
 * @property CouponAudience $audience
 * @property list<int>|null $category_ids
 * @property list<string>|null $country_codes
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 */
#[Fillable([
    'code', 'description', 'type', 'value', 'currency', 'max_uses', 'max_uses_per_user', 'starts_at', 'ends_at',
    'min_entries', 'category_ids', 'country_codes', 'audience', 'combinable_with_early_bird', 'is_active', 'batch',
])]
class Coupon extends Model
{
    /** @use HasFactory<CouponFactory> */
    use HasFactory, LogsActivity;

    protected $attributes = [
        'audience' => 'anyone',
        'combinable_with_early_bird' => true,
        'is_active' => true,
        'min_entries' => 0,
        'max_uses_per_user' => 1,
    ];

    protected static function booted(): void
    {
        static::saving(fn (Coupon $coupon) => $coupon->code = self::normalize($coupon->code));
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'audience' => CouponAudience::class,
            'value' => 'integer',
            'max_uses' => 'integer',
            'max_uses_per_user' => 'integer',
            'min_entries' => 'integer',
            'category_ids' => 'array',
            'country_codes' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'combinable_with_early_bird' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public static function normalize(string $code): string
    {
        return Str::upper(trim($code));
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('coupons')
            ->logOnly(['code', 'type', 'value', 'currency', 'max_uses', 'starts_at', 'ends_at', 'is_active'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * The only account that may use a personal coupon (referral discounts and rewards, Phase 24).
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return HasMany<CouponRedemption, $this>
     */
    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    /**
     * @return HasMany<CouponReservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(CouponReservation::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeCode(Builder $query, string $code): void
    {
        $query->where('code', self::normalize($code));
    }

    /**
     * "20% off", "USD 10 off", "2 free entries".
     */
    public function summary(): string
    {
        return match ($this->type) {
            CouponType::Percent => __(':value% off', ['value' => $this->value]),
            CouponType::Fixed => __(':amount off', ['amount' => (new Money($this->value, (string) $this->currency))->format()]),
            CouponType::FreeEntries => trans_choice(':count free entry|:count free entries', $this->value, ['count' => $this->value]),
        };
    }
}
