<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A user on the jury of one edition. The public profile (JuryMember) is
 * optional and only for the website; judging never shows it to entrants.
 *
 * @property Carbon|null $invited_at
 */
#[Fillable(['user_id', 'edition_id', 'jury_member_id', 'is_chair', 'is_active', 'invited_at'])]
class Judge extends Model
{
    use LogsActivity;

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['is_chair' => 'boolean', 'is_active' => 'boolean', 'invited_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('judging')->logOnly(['is_chair', 'is_active', 'jury_member_id'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * @return BelongsTo<JuryMember, $this>
     */
    public function juryMember(): BelongsTo
    {
        return $this->belongsTo(JuryMember::class);
    }

    /**
     * @return HasMany<RoundAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(RoundAssignment::class);
    }

    /**
     * @return HasMany<ConflictOfInterest, $this>
     */
    public function conflicts(): HasMany
    {
        return $this->hasMany(ConflictOfInterest::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }
}
