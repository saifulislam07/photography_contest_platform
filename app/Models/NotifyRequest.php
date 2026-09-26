<?php

namespace App\Models;

use App\Models\Concerns\HasDoubleOptIn;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * "Tell me when entries open" sign-up. Phase 12 emails confirmed requests when
 * an edition is announced.
 *
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $confirmation_sent_at
 */
#[Fillable(['email', 'locale', 'source'])]
#[Hidden(['token'])]
class NotifyRequest extends Model
{
    use HasDoubleOptIn;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime', 'confirmation_sent_at' => 'datetime'];
    }
}
