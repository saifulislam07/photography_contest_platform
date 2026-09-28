<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A parent or guardian agreed that an entrant under 18 may enter an edition.
 * Confirmed from a link emailed to the guardian; timestamp and IP are kept as proof.
 *
 * @property Carbon $requested_at
 * @property Carbon|null $confirmed_at
 */
#[Fillable(['user_id', 'edition_id', 'guardian_name', 'guardian_email', 'requested_ip', 'requested_at'])]
#[Hidden(['token'])]
class GuardianConsent extends Model
{
    use LogsActivity;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['requested_at' => 'datetime', 'confirmed_at' => 'datetime'];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('privacy')->logOnly(['guardian_name', 'confirmed_at'])->logOnlyDirty()->dontLogEmptyChanges();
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

    public function isConfirmed(): bool
    {
        return $this->confirmed_at !== null;
    }

    /**
     * New token (only its hash is stored); returns the plain value for the email link.
     */
    public function issueToken(): string
    {
        $plain = Str::random(48);
        $this->forceFill(['token' => hash('sha256', $plain), 'confirmed_at' => null, 'confirmed_ip' => null, 'confirmed_user_agent' => null]);

        return $plain;
    }

    public static function findByToken(string $plain): ?self
    {
        return static::query()->where('token', hash('sha256', $plain))->first();
    }
}
