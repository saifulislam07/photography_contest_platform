<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A judge must not judge an entrant (all their entries) or one entry.
 * Declared by the judge (Phase 16 interface) or by an admin.
 *
 * @property string $declared_by judge | admin
 */
#[Fillable(['judge_id', 'edition_id', 'user_id', 'entry_id', 'reason', 'declared_by', 'declared_by_user_id'])]
class ConflictOfInterest extends Model
{
    use LogsActivity;

    protected $table = 'conflicts_of_interest';

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('judging')->logOnly(['judge_id', 'user_id', 'entry_id', 'declared_by'])->logOnlyDirty();
    }

    /**
     * @return BelongsTo<Judge, $this>
     */
    public function judge(): BelongsTo
    {
        return $this->belongsTo(Judge::class);
    }

    /**
     * The entrant (every entry of theirs is off limits).
     *
     * @return BelongsTo<User, $this>
     */
    public function entrant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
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
    public function declaredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'declared_by_user_id');
    }
}
