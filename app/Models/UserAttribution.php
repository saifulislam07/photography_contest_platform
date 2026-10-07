<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Where an account came from: the UTM parameters and referrer of its first visit
 * (App\Services\Analytics\Attribution). Saved at registration, only when the visitor
 * accepted analytics cookies. No row = unknown.
 *
 * @property Carbon|null $first_seen_at
 */
#[Fillable(['user_id', 'source', 'medium', 'campaign', 'term', 'content', 'referrer_host', 'landing_path', 'first_seen_at'])]
class UserAttribution extends Model
{
    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['first_seen_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
