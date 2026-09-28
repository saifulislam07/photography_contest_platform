<?php

namespace App\Models;

use App\Data\Money;
use App\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Money given back for (part of) a payment, through the gateway's refund API.
 *
 * @property RefundStatus $status
 * @property array<string, mixed>|null $raw_response
 * @property Carbon|null $processed_at
 */
#[Fillable(['order_id', 'payment_id', 'amount', 'currency', 'reason', 'status', 'requested_by', 'gateway_refund_id', 'raw_response', 'failure_reason', 'processed_at'])]
class Refund extends Model
{
    use LogsActivity;

    protected $attributes = ['status' => 'pending'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => RefundStatus::class,
            'amount' => 'integer',
            'raw_response' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('refunds')->logOnly(['status', 'amount', 'reason'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Payment, $this>
     */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function creditNote(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function money(): Money
    {
        return new Money($this->amount, $this->currency);
    }
}
