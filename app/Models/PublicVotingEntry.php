<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An entry in a People's Choice pool, with its count of confirmed, not voided
 * votes (App\Services\Voting\VoteTally keeps it current).
 *
 * @property int $votes_count
 * @property Carbon|null $notified_at
 */
#[Fillable(['round_id', 'entry_id', 'category_id'])]
class PublicVotingEntry extends Model
{
    protected $attributes = ['votes_count' => 0];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['votes_count' => 'integer', 'notified_at' => 'datetime'];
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
}
