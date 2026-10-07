<?php

namespace App\Models;

use App\Enums\VoteFlag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One voter's vote for one entry. It counts only once confirmed from the emailed
 * link, and stops counting when staff void it. The voter is known by salted
 * hashes only (App\Services\Voting\VoterFingerprint); no plain email or IP is kept.
 *
 * @property int $round_id
 * @property int $entry_id
 * @property int $category_id
 * @property list<string>|null $flags
 * @property int|null $slot
 * @property Carbon|null $token_expires_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $flagged_at
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $voided_at
 */
class PublicVote extends Model
{
    /** Written by the voting actions only, never from request input. */
    protected $guarded = ['id'];

    protected $hidden = ['token_hash'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'flags' => 'array',
            'token_expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'flagged_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'voided_at' => 'datetime',
            'slot' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<PublicVotingRound, $this>
     */
    public function round(): BelongsTo
    {
        return $this->belongsTo(PublicVotingRound::class, 'round_id');
    }

    /**
     * @return BelongsTo<Entry, $this>
     */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    /**
     * Votes that count: confirmed and not voided.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->whereNotNull('confirmed_at')->whereNull('voided_at');
    }

    /**
     * Flagged, still counting, and nobody has looked at them yet.
     *
     * @param  Builder<self>  $query
     */
    public function scopeAwaitingReview(Builder $query): void
    {
        $query->whereNotNull('flagged_at')->whereNull('reviewed_at')->whereNull('voided_at')->whereNotNull('confirmed_at');
    }

    /**
     * The vote an emailed confirmation link belongs to (only its sha256 is stored).
     */
    public static function findByToken(string $token): ?self
    {
        return strlen($token) === 48 ? self::query()->where('token_hash', hash('sha256', $token))->first() : null;
    }

    public function counts(): bool
    {
        return $this->confirmed_at !== null && $this->voided_at === null;
    }

    /**
     * @return list<VoteFlag>
     */
    public function flagCases(): array
    {
        return array_values(array_filter(array_map(fn ($flag) => VoteFlag::tryFrom((string) $flag), $this->flags ?? [])));
    }

    /**
     * A short, stable label for a hash on the review screen.
     */
    public static function shortHash(?string $hash): string
    {
        return $hash === null ? '—' : substr($hash, 0, 8);
    }
}
