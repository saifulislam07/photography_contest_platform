<?php

namespace App\Models;

use App\Enums\VerificationItem;
use App\Enums\VerificationStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Proof asked from the entrant of a shortlisted entry (original / RAW files,
 * releases). requested → submitted → verified | failed; requested past the due
 * date → expired (an admin decides).
 *
 * @property list<string> $requested_items
 * @property VerificationStatus $status
 * @property Carbon $due_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $decided_at
 */
#[Fillable(['entry_id', 'requested_items', 'message', 'due_at', 'status', 'user_notes', 'submitted_at', 'admin_notes', 'requested_by', 'decided_by', 'decided_at'])]
class VerificationRequest extends Model
{
    use LogsActivity;

    protected $attributes = ['status' => 'requested'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'requested_items' => 'array',
            'status' => VerificationStatus::class,
            'due_at' => 'datetime',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('verification')->logOnly(['status', 'due_at', 'admin_notes'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Entry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /**
     * @return HasMany<Upload, $this>
     */
    public function uploads(): HasMany
    {
        return $this->hasMany(Upload::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * Not decided yet: requested, submitted or expired.
     *
     * @param  Builder<self>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [VerificationStatus::Requested, VerificationStatus::Submitted, VerificationStatus::Expired]);
    }

    /**
     * @return list<string>
     */
    public function itemLabels(): array
    {
        return array_map(fn (string $item) => VerificationItem::tryFrom($item)?->label() ?? $item, $this->requested_items);
    }

    public function acceptsFiles(): bool
    {
        return in_array($this->status, [VerificationStatus::Requested, VerificationStatus::Submitted], true) && $this->due_at->isFuture();
    }
}
