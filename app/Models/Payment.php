<?php

namespace App\Models;

use App\Data\Money;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One payment attempt of an order at a gateway. raw_request/raw_response are
 * stored with secrets redacted (App\Services\Payments\PaymentLog).
 *
 * @property PaymentStatus $status
 * @property array<string, mixed>|null $raw_request
 * @property array<string, mixed>|null $raw_response
 * @property Carbon|null $verified_at
 */
#[Fillable(['gateway', 'gateway_transaction_id', 'amount', 'currency', 'status', 'raw_request', 'raw_response', 'verified_at'])]
class Payment extends Model
{
    protected $attributes = ['status' => 'initiated'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'integer',
            'raw_request' => 'array',
            'raw_response' => 'array',
            'verified_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return HasMany<Refund, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function money(): Money
    {
        return new Money($this->amount, $this->currency);
    }
}
