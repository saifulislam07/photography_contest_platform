<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Proof that a one-off email (reminder, abandoned cart, announcement) went to
 * an address. The unique (email, key) index guarantees it goes only once.
 *
 * @property Carbon $sent_at
 */
#[Fillable(['user_id', 'email', 'key', 'sent_at'])]
class ReminderSend extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    /**
     * Claim the send. True only for the one caller that inserted the row, even
     * with several schedulers or workers racing.
     */
    public static function claim(string $email, string $key, ?int $userId = null): bool
    {
        return DB::table('reminder_sends')->insertOrIgnore([
            'user_id' => $userId,
            'email' => Str::lower(trim($email)),
            'key' => $key,
            'sent_at' => now(),
        ]) === 1;
    }
}
