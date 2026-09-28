<?php

namespace App\Models;

use App\Enums\PrivacyRequestStatus;
use App\Enums\PrivacyRequestType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A user's data export or account deletion. Rows outlive the account
 * (user_id becomes null) so the admin list shows what was done and when.
 *
 * @property PrivacyRequestType $type
 * @property PrivacyRequestStatus $status
 * @property Carbon|null $scheduled_for
 * @property Carbon|null $expires_at
 * @property Carbon|null $completed_at
 */
#[Fillable(['user_id', 'type', 'status', 'outcome', 'scheduled_for', 'disk', 'path', 'expires_at', 'completed_at', 'error'])]
class PrivacyRequest extends Model
{
    use LogsActivity;

    /** Days between the deletion request and its execution (cancellable meanwhile). */
    public const GRACE_DAYS = 14;

    /** Days a data export can be downloaded. */
    public const EXPORT_DAYS = 7;

    /** Private disk for export ZIPs. */
    public const DISK = 'local';

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => PrivacyRequestType::class,
            'status' => PrivacyRequestStatus::class,
            'scheduled_for' => 'datetime',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('privacy')->logOnly(['type', 'status', 'outcome', 'scheduled_for'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOpenDeletion(Builder $query): void
    {
        $query->where('type', PrivacyRequestType::Deletion)->where('status', PrivacyRequestStatus::Scheduled);
    }

    public function isDownloadable(): bool
    {
        return $this->type === PrivacyRequestType::Export
            && $this->status === PrivacyRequestStatus::Ready
            && $this->path !== null
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }
}
