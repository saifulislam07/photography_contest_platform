<?php

namespace App\Actions\Auth;

use App\Enums\Role;
use App\Exceptions\SocialLoginException;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialiteUser;

/**
 * Resolves the local user for a Google sign-in.
 *
 * 1. A known Google account logs in its linked user.
 * 2. Otherwise an existing user with the same email is linked — only when BOTH
 *    Google and our record say the email is verified (prevents account takeover).
 * 3. Otherwise a new photographer account is created.
 */
class LoginWithGoogle
{
    public const PROVIDER = 'google';

    public function handle(SocialiteUser $googleUser): User
    {
        $email = Str::lower((string) $googleUser->getEmail());

        if ($email === '') {
            throw new SocialLoginException('Your Google account did not share an email address.');
        }

        $account = SocialAccount::query()
            ->with('user')
            ->where('provider', self::PROVIDER)
            ->where('provider_id', (string) $googleUser->getId())
            ->first();

        if ($account !== null) {
            $account->update(['email' => $email, 'avatar' => $googleUser->getAvatar()]);

            return $account->user;
        }

        $googleVerified = $this->googleEmailVerified($googleUser);

        return DB::transaction(function () use ($googleUser, $email, $googleVerified) {
            $user = User::query()->where('email', $email)->first();

            if ($user !== null) {
                if (! $googleVerified || ! $user->hasVerifiedEmail()) {
                    throw new SocialLoginException(
                        'An account with this email already exists. Log in with your password and verify your email before connecting Google.'
                    );
                }
            } else {
                $user = User::create([
                    'name' => $googleUser->getName() ?: Str::before($email, '@'),
                    'email' => $email,
                    'password' => Str::password(40),
                ]);

                if ($googleVerified) {
                    $user->markEmailAsVerified();
                }

                $user->assignRole(Role::Photographer->value);

                event(new Registered($user));
            }

            $user->socialAccounts()->create([
                'provider' => self::PROVIDER,
                'provider_id' => (string) $googleUser->getId(),
                'email' => $email,
                'avatar' => $googleUser->getAvatar(),
            ]);

            activity('auth')->causedBy($user)->performedOn($user)->event('social_linked')
                ->withProperties(['provider' => self::PROVIDER])
                ->log('Connected Google account');

            return $user;
        });
    }

    private function googleEmailVerified(SocialiteUser $googleUser): bool
    {
        $raw = method_exists($googleUser, 'getRaw') ? $googleUser->getRaw() : [];

        $flag = $raw['email_verified'] ?? $raw['verified_email'] ?? false;

        return $flag === true || $flag === 'true';
    }
}
