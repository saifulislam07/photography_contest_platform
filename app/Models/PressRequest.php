<?php

namespace App\Models;

use App\Enums\PressRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A journalist asking for the press downloads (name, outlet, email). Staff approve it;
 * the emailed link then opens the downloads until access_expires_at.
 *
 * @property PressRequestStatus $status
 * @property Carbon|null $decided_at
 * @property Carbon|null $access_expires_at
 * @property Carbon|null $last_download_at
 */
#[Fillable(['name', 'outlet', 'email', 'website', 'message', 'ip'])]
class PressRequest extends Model
{
    use LogsActivity;

    protected $attributes = ['status' => 'pending'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => PressRequestStatus::class,
            'decided_at' => 'datetime',
            'access_expires_at' => 'datetime',
            'last_download_at' => 'datetime',
            'downloads_count' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('press')->logOnly(['status', 'access_expires_at', 'decision_note'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function hasAccess(): bool
    {
        return $this->status === PressRequestStatus::Approved
            && $this->access_expires_at !== null
            && $this->access_expires_at->isFuture();
    }
}
