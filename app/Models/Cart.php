<?php

namespace App\Models;

use App\Enums\CartStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A photographer's cart for one edition. Only one may be open at a time
 * (unique user_id + edition_id + open_marker). Pricing is Phase 10.
 *
 * @property CartStatus $status
 * @property Carbon|null $checked_out_at
 */
#[Fillable(['currency', 'coupon_code'])]
class Cart extends Model
{
    protected $attributes = ['status' => 'open', 'open_marker' => true];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => CartStatus::class,
            'open_marker' => 'boolean',
            'checked_out_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * @return HasMany<CartItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class)->orderBy('id');
    }

    /**
     * Close the cart; the open_marker is cleared so a new cart can be opened.
     */
    public function close(CartStatus $status): void
    {
        $this->forceFill([
            'status' => $status,
            'open_marker' => null,
            'checked_out_at' => $status === CartStatus::CheckedOut ? now() : $this->checked_out_at,
        ])->save();
    }
}
