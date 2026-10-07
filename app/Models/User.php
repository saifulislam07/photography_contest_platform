<?php

namespace App\Models;

use App\Enums\Role;
use App\Notifications\ResetPassword;
use App\Notifications\VerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property array<string, bool>|null $notification_preferences
 * @property int|null $sponsor_id
 */
#[Fillable(['name', 'email', 'password', 'country', 'terms_accepted_at'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'signup_ip_hash', 'last_login_ip_hash'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, TwoFactorAuthenticatable;

    /** Known on new instances too (the blocked check runs on every request). */
    protected $attributes = [
        'blocked_at' => null,
        'blocked_reason' => null,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'notification_preferences' => 'array',
            'blocked_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** Email categories a user can opt in/out of. Transactional emails ignore these. */
    public const NOTIFICATION_DEFAULTS = [
        'marketing' => false,
        'reminders' => true,
        'results' => true,
    ];

    /**
     * Queued, template-based verification email (App\Notifications\VerifyEmail).
     */
    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmail);
    }

    /**
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPassword($token));
    }

    /**
     * Stored preferences merged over the defaults.
     *
     * @return array<string, bool>
     */
    public function notificationPreferences(): array
    {
        $stored = is_array($this->notification_preferences) ? $this->notification_preferences : [];

        return array_map('boolval', array_merge(self::NOTIFICATION_DEFAULTS, array_intersect_key($stored, self::NOTIFICATION_DEFAULTS)));
    }

    public function wantsNotification(string $category): bool
    {
        return $this->notificationPreferences()[$category] ?? false;
    }

    /**
     * @return HasOne<Profile, $this>
     */
    public function profile(): HasOne
    {
        return $this->hasOne(Profile::class);
    }

    /**
     * Where the account came from (first-visit UTM / referrer, Phase 23).
     *
     * @return HasOne<UserAttribution, $this>
     */
    public function attribution(): HasOne
    {
        return $this->hasOne(UserAttribution::class);
    }

    /**
     * The account's ambassador page, if it has one (Phase 24).
     *
     * @return HasOne<Ambassador, $this>
     */
    public function ambassador(): HasOne
    {
        return $this->hasOne(Ambassador::class);
    }

    /**
     * People this account brought in with its referral link.
     *
     * @return HasMany<Referral, $this>
     */
    public function referralsMade(): HasMany
    {
        return $this->hasMany(Referral::class, 'referrer_id');
    }

    /**
     * How this account was referred, if it was.
     *
     * @return HasOne<Referral, $this>
     */
    public function referral(): HasOne
    {
        return $this->hasOne(Referral::class, 'referred_id');
    }

    /**
     * The personal referral code, created on first use (short, unambiguous letters and digits).
     */
    public function referralCode(): string
    {
        if ($this->referral_code === null) {
            do {
                $code = substr(str_shuffle(str_repeat('ABCDEFGHJKMNPQRSTUVWXYZ23456789', 3)), 0, 8);
            } while (self::query()->where('referral_code', $code)->exists());

            $this->forceFill(['referral_code' => $code])->saveQuietly();
        }

        return (string) $this->referral_code;
    }

    /**
     * The profile, created on first use.
     */
    public function profileOrCreate(): Profile
    {
        return $this->profile()->firstOrCreate([]);
    }

    /**
     * @return HasMany<TermsAcceptance, $this>
     */
    public function termsAcceptances(): HasMany
    {
        return $this->hasMany(TermsAcceptance::class);
    }

    /**
     * @return HasMany<Entry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<Cart, $this>
     */
    public function carts(): HasMany
    {
        return $this->hasMany(Cart::class);
    }

    /**
     * The sponsor a sponsor-viewer login reports on (Phase 19).
     *
     * @return BelongsTo<Sponsor, $this>
     */
    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }

    public function isSponsorViewer(): bool
    {
        return $this->hasRole(Role::SponsorViewer->value) && $this->sponsor_id !== null;
    }

    /**
     * @return HasMany<SocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function isStaff(): bool
    {
        return $this->hasAnyRole(Role::values(Role::staff()));
    }

    public function isJudge(): bool
    {
        return $this->hasRole(Role::Judge->value);
    }

    /**
     * The photographer panel (/account) is for entrants. Staff use the admin (with its
     * own profile page) unless they also hold the photographer role.
     * JUDGE PROFILE SLOT: judges keep /account until the judging area has a profile page.
     */
    public function usesPhotographerPanel(): bool
    {
        return $this->hasRole(Role::Photographer->value) || (! $this->isStaff() && ! $this->hasRole(Role::SponsorViewer->value));
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(Role::SuperAdmin->value);
    }

    public function requiresTwoFactor(): bool
    {
        return $this->hasAnyRole(Role::values(Role::requiringTwoFactor()));
    }

    public function hasConfirmedTwoFactor(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }
}
