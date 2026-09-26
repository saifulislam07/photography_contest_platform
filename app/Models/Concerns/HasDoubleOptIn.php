<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Double opt-in for email lists. Only a SHA-256 hash of the emailed token is
 * stored, so a database leak cannot be used to confirm addresses.
 *
 * @mixin Model
 */
trait HasDoubleOptIn
{
    /**
     * Rotate the confirmation token and return the plain value for the email link.
     */
    public function issueToken(): string
    {
        $plain = Str::random(48);

        $this->forceFill(['token' => hash('sha256', $plain), 'confirmation_sent_at' => now()])->save();

        return $plain;
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeWhereToken(Builder $query, string $plain): void
    {
        $query->where('token', hash('sha256', $plain));
    }

    /**
     * @param  Builder<static>  $query
     */
    public function scopeConfirmed(Builder $query): void
    {
        $query->whereNotNull('confirmed_at');
    }

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }
}
