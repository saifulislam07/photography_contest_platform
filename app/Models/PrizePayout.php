<?php

namespace App\Models;

use App\Data\Money;
use App\Enums\PayoutMethod;
use App\Enums\PayoutStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Paying out a cash prize. The winner's payment details are encrypted at rest
 * (APP_KEY) and never written to the activity log.
 *
 * @property PayoutMethod|null $method
 * @property array<string, string>|null $details
 * @property PayoutStatus $status
 * @property Carbon|null $details_submitted_at
 * @property Carbon|null $paid_at
 */
#[Fillable(['award_id', 'user_id', 'method', 'details', 'amount', 'currency', 'status', 'reference', 'notes', 'details_submitted_at', 'paid_at', 'updated_by'])]
class PrizePayout extends Model
{
    use LogsActivity;

    protected $attributes = ['status' => 'awaiting_details'];

    /** @var list<string> */
    protected $hidden = ['details'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'method' => PayoutMethod::class,
            'details' => 'encrypted:array',
            'status' => PayoutStatus::class,
            'amount' => 'integer',
            'details_submitted_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Never the details.
        return LogOptions::defaults()->useLogName('payouts')->logOnly(['method', 'status', 'reference', 'paid_at'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Award, $this>
     */
    public function award(): BelongsTo
    {
        return $this->belongsTo(Award::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function money(): Money
    {
        return new Money($this->amount, $this->currency);
    }
}
