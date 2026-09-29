<?php

namespace App\Models;

use App\Enums\AdvanceRule;
use App\Enums\AggregationMethod;
use App\Enums\RoundStage;
use App\Enums\RoundStatus;
use App\Enums\ScoringMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One round of judging for a category (or all categories) of an edition.
 * Rounds of the same scope run in `sequence`; round 1 takes submitted
 * entries, later rounds take the entries advanced from the round before.
 *
 * @property RoundStage $stage
 * @property ScoringMethod $method
 * @property AggregationMethod $aggregation
 * @property Carbon|null $advanced_at
 * @property AdvanceRule $advance_rule
 * @property RoundStatus $status
 * @property Carbon|null $opens_at
 * @property Carbon|null $closes_at
 * @property Carbon|null $assignments_generated_at
 */
#[Fillable([
    'edition_id', 'category_id', 'name', 'stage', 'sequence', 'method', 'scale_min', 'scale_max', 'aggregation', 'normalize_scores', 'judges_per_entry',
    'show_titles', 'show_captions', 'show_series_statement', 'advance_rule', 'advance_value', 'opens_at', 'closes_at',
])]
class JudgingRound extends Model
{
    use LogsActivity;

    protected $attributes = ['status' => 'draft', 'aggregation' => 'mean', 'normalize_scores' => false];

    protected static function booted(): void
    {
        // Each round gets its own seed: assignments are repeatable but not guessable across rounds.
        static::creating(function (self $round) {
            $round->seed ??= random_int(1, 2_000_000_000);
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'stage' => RoundStage::class,
            'method' => ScoringMethod::class,
            'aggregation' => AggregationMethod::class,
            'normalize_scores' => 'boolean',
            'advanced_at' => 'datetime',
            'advance_rule' => AdvanceRule::class,
            'status' => RoundStatus::class,
            'sequence' => 'integer',
            'scale_min' => 'integer',
            'scale_max' => 'integer',
            'judges_per_entry' => 'integer',
            'show_titles' => 'boolean',
            'show_captions' => 'boolean',
            'show_series_statement' => 'boolean',
            'advance_value' => 'float',
            'seed' => 'integer',
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'assignments_generated_at' => 'datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('judging')
            ->logOnly(['name', 'status', 'method', 'judges_per_entry', 'advance_rule', 'advance_value', 'opens_at', 'closes_at'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Edition, $this>
     */
    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return HasMany<RoundEntry, $this>
     */
    public function roundEntries(): HasMany
    {
        return $this->hasMany(RoundEntry::class, 'round_id');
    }

    /**
     * @return HasMany<RoundAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(RoundAssignment::class, 'round_id');
    }

    /**
     * Rounds judging the same entries: same edition and same category (or both "all").
     *
     * @param  Builder<self>  $query
     */
    public function scopeSameScopeAs(Builder $query, self $round): void
    {
        $query->where('edition_id', $round->edition_id)
            ->when($round->category_id, fn (Builder $q, $id) => $q->where('category_id', $id), fn (Builder $q) => $q->whereNull('category_id'));
    }

    /**
     * The round before this one in the same scope, if any.
     */
    public function previousRound(): ?self
    {
        return self::query()->sameScopeAs($this)->where('sequence', '<', $this->sequence)->orderByDesc('sequence')->first();
    }

    public function isEditable(): bool
    {
        return $this->status === RoundStatus::Draft;
    }

    public function isKMode(): bool
    {
        return $this->judges_per_entry !== null;
    }

    public function scopeLabel(): string
    {
        return $this->category_id === null ? 'All categories' : (string) $this->category->name;
    }
}
