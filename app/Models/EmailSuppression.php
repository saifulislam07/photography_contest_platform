<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An address we must not email any more: it hard-bounced, complained about spam,
 * or an admin blocked it. Checked before every send (App\Listeners\MailDeliverySubscriber).
 *
 * @property string $reason bounce | complaint | manual
 */
#[Fillable(['email', 'reason', 'provider', 'details'])]
class EmailSuppression extends Model
{
    use LogsActivity;

    public const REASONS = ['bounce' => 'Hard bounce', 'complaint' => 'Spam complaint', 'manual' => 'Blocked by admin'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('emails')->logOnly(['email', 'reason', 'provider'])->logOnlyDirty();
    }

    public static function isSuppressed(string $email): bool
    {
        return static::query()->where('email', Str::lower(trim($email)))->exists();
    }

    /**
     * Idempotent: the first reason is kept.
     */
    public static function suppress(string $email, string $reason, ?string $provider = null, ?string $details = null): self
    {
        return static::query()->firstOrCreate(
            ['email' => Str::lower(trim($email))],
            ['reason' => $reason, 'provider' => $provider, 'details' => $details !== null ? Str::limit($details, 250) : null],
        );
    }

    public function reasonLabel(): string
    {
        return self::REASONS[$this->reason] ?? $this->reason;
    }
}
