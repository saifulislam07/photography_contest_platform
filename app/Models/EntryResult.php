<?php

namespace App\Models;

use App\Enums\ResultStage;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An entry's result: the stage it reached (computed from the rounds reached and
 * awards, or overridden by staff with a reason). Embargoed until the edition's
 * results are published.
 *
 * @property ResultStage $stage
 * @property ResultStage $computed_stage
 * @property float|null $score
 * @property Carbon|null $overridden_at
 * @property Carbon|null $notified_at
 */
#[Fillable(['entry_id', 'edition_id', 'stage', 'computed_stage', 'rank', 'score', 'override_reason', 'overridden_by', 'overridden_at', 'notified_at'])]
class EntryResult extends Model
{
    use LogsActivity;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'stage' => ResultStage::class,
            'computed_stage' => ResultStage::class,
            'rank' => 'integer',
            'score' => 'float',
            'overridden_at' => 'datetime',
            'notified_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('results')->logOnly(['stage', 'override_reason'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Entry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function overrider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'overridden_by');
    }

    public function isOverridden(): bool
    {
        return $this->overridden_at !== null;
    }
}
