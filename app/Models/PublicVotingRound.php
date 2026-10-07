<?php

namespace App\Models;

use App\Enums\VotingPool;
use App\Enums\VotingStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Translatable\HasTranslations;

/**
 * A People's Choice public vote of an edition (Phase 22). Its pool is fixed when it
 * opens; it can only open once the judging of those entries is finalized
 * (App\Services\Voting\JudgingGuard), so the public never sees work still being judged.
 *
 * @property VotingPool $pool
 * @property VotingStatus $status
 * @property Carbon|null $opens_at
 * @property Carbon|null $closes_at
 * @property Carbon|null $opened_at
 * @property Carbon|null $closed_at
 * @property Carbon|null $entrants_notified_at
 * @property Carbon|null $scanned_at
 */
#[Fillable(['name', 'description', 'pool', 'opens_at', 'closes_at', 'votes_per_voter', 'show_live_counts', 'show_photographers', 'prize_id'])]
class PublicVotingRound extends Model
{
    use HasTranslations, LogsActivity;

    /** Slugs the public routes use for something else. */
    private const RESERVED_SLUGS = ['confirm'];

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected $attributes = ['status' => 'draft', 'votes_per_voter' => 1, 'show_live_counts' => false, 'show_photographers' => false];

    protected static function booted(): void
    {
        static::creating(function (self $round) {
            $round->slug ??= self::uniqueSlug($round);
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'pool' => VotingPool::class,
            'status' => VotingStatus::class,
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'entrants_notified_at' => 'datetime',
            'scanned_at' => 'datetime',
            'votes_per_voter' => 'integer',
            'show_live_counts' => 'boolean',
            'show_photographers' => 'boolean',
            'prize_id' => 'integer',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('voting')
            ->logOnly(['name', 'status', 'pool', 'opens_at', 'closes_at', 'votes_per_voter', 'show_live_counts', 'show_photographers', 'prize_id'])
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
     * @return BelongsTo<Prize, $this>
     */
    public function prize(): BelongsTo
    {
        return $this->belongsTo(Prize::class);
    }

    /**
     * @return HasMany<PublicVotingEntry, $this>
     */
    public function poolEntries(): HasMany
    {
        return $this->hasMany(PublicVotingEntry::class, 'round_id');
    }

    /**
     * @return HasMany<PublicVote, $this>
     */
    public function votes(): HasMany
    {
        return $this->hasMany(PublicVote::class, 'round_id');
    }

    /**
     * Opened and started: visible on the public site (open or already closed).
     *
     * @param  Builder<self>  $query
     */
    public function scopePublic(Builder $query): void
    {
        $query->where('status', '!=', VotingStatus::Draft->value)->whereNotNull('opens_at')->where('opens_at', '<=', now());
    }

    public function isEditable(): bool
    {
        return $this->status === VotingStatus::Draft;
    }

    public function isPublic(): bool
    {
        return $this->status !== VotingStatus::Draft && $this->opens_at !== null && ! $this->opens_at->isFuture();
    }

    public function isAcceptingVotes(): bool
    {
        return $this->status === VotingStatus::Open && $this->isPublic()
            && $this->closes_at !== null && $this->closes_at->isFuture();
    }

    /**
     * Voting is over: closed by staff or past its closing date.
     */
    public function hasEnded(): bool
    {
        return $this->status === VotingStatus::Closed
            || ($this->status === VotingStatus::Open && $this->closes_at !== null && ! $this->closes_at->isFuture());
    }

    /**
     * Photographers are named once the edition's results are out, or earlier if the round allows it.
     */
    public function showsPhotographers(): bool
    {
        return $this->show_photographers || $this->edition->resultsArePublished();
    }

    public function title(): string
    {
        return (string) $this->getTranslation('name', app()->getLocale());
    }

    private static function uniqueSlug(self $round): string
    {
        $base = Str::slug((string) $round->getTranslation('name', (string) array_key_first(config('contest.locales')))) ?: 'peoples-choice';
        $base = Str::limit($base, 100, '');
        $base = in_array($base, self::RESERVED_SLUGS, true) ? $base.'-vote' : $base;
        $slug = $base;

        for ($i = 2; self::query()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }
}
