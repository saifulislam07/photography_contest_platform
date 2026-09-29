<?php

namespace App\Models;

use App\Enums\AppealStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An entrant contests the disqualification of an entry — once per entry
 * (unique entry_id), within config('contest.appeal_days') of the decision.
 *
 * @property AppealStatus $status
 * @property Carbon|null $decided_at
 */
#[Fillable(['entry_id', 'user_id', 'reason', 'status', 'decision', 'decided_by', 'decided_at'])]
class Appeal extends Model
{
    use LogsActivity;

    protected $attributes = ['status' => 'pending'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['status' => AppealStatus::class, 'decided_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('appeals')->logOnly(['status', 'decision'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Entry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
