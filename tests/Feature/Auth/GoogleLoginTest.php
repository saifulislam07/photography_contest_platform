<?php

use App\Enums\Role;
use App\Models\SocialAccount;
use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

function fakeGoogleUser(array $overrides = [], bool $emailVerified = true): GoogleUser
{
    $data = [
        'id' => 'google-123',
        'name' => 'Karim Hossain',
        'email' => 'karim@example.com',
        'avatar' => 'https://example.com/a.jpg',
        ...$overrides,
    ];

    $user = (new GoogleUser)->map($data);
    $user->setRaw([...$data, 'email_verified' => $emailVerified]);

    Socialite::shouldReceive('driver->user')->andReturn($user);

    return $user;
}

it('redirects to Google', function () {
    $this->get(route('auth.google.redirect'))->assertRedirectContains('accounts.google.com');
});

it('creates a verified photographer for a new Google user', function () {
    fakeGoogleUser();

    $this->get(route('auth.google.callback'))->assertRedirect(route('account.dashboard'));

    $user = User::sole();

    expect($user->email)->toBe('karim@example.com')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->hasRole(Role::Photographer->value))->toBeTrue()
        ->and($user->socialAccounts()->where('provider', 'google')->value('provider_id'))->toBe('google-123');

    $this->assertAuthenticatedAs($user);
});

it('links Google to an existing verified account with the same email', function () {
    $existing = User::factory()->create(['email' => 'karim@example.com']);
    fakeGoogleUser(['email' => 'KARIM@example.com']);

    $this->get(route('auth.google.callback'))->assertRedirect(route('account.dashboard'));

    expect(User::count())->toBe(1)
        ->and(SocialAccount::sole()->user_id)->toBe($existing->id);

    $this->assertAuthenticatedAs($existing);
});

it('refuses to link when the local account is not verified', function () {
    User::factory()->unverified()->create(['email' => 'karim@example.com']);
    fakeGoogleUser();

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(SocialAccount::count())->toBe(0);
});

it('refuses to link when Google has not verified the email', function () {
    User::factory()->create(['email' => 'karim@example.com']);
    fakeGoogleUser(emailVerified: false);

    $this->get(route('auth.google.callback'))->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(SocialAccount::count())->toBe(0);
});

it('logs in the linked user on later Google sign-ins', function () {
    $user = User::factory()->create(['email' => 'old@example.com']);
    $user->socialAccounts()->create(['provider' => 'google', 'provider_id' => 'google-123']);
    fakeGoogleUser(['email' => 'new@example.com']);

    $this->get(route('auth.google.callback'))->assertRedirect(route('account.dashboard'));

    $this->assertAuthenticatedAs($user);
    expect(User::count())->toBe(1);
});

it('sends users with two-factor enabled to the challenge instead of logging them in', function () {
    $user = User::factory()->withTwoFactor()->create(['email' => 'karim@example.com']);
    $user->socialAccounts()->create(['provider' => 'google', 'provider_id' => 'google-123']);
    fakeGoogleUser();

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('two-factor.login'))
        ->assertSessionHas('login.id', $user->id);

    $this->assertGuest();
});

it('handles Google errors gracefully', function () {
    Socialite::shouldReceive('driver->user')->andThrow(new RuntimeException('invalid state'));

    $this->get(route('auth.google.callback'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');
});
