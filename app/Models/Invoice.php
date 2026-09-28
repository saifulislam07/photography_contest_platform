<?php

namespace App\Models;

use App\Data\Money;
use App\Enums\InvoiceType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An invoice (for a paid order) or a credit note (for a refund). The PDF is made
 * on the queue; `path` is null until then.
 *
 * @property InvoiceType $type
 * @property Carbon $issued_at
 */
class Invoice extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => InvoiceType::class,
            'amount' => 'integer',
            'issued_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'number';
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Refund, $this>
     */
    public function refund(): BelongsTo
    {
        return $this->belongsTo(Refund::class);
    }

    public function money(): Money
    {
        return new Money($this->amount, $this->currency);
    }

    public function filename(): string
    {
        return $this->number.'.pdf';
    }
}
