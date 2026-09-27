<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

function registrationData(array $overrides = []): array
{
    return [
        'name' => 'Ayesha Rahman',
        'email' => 'Ayesha@Example.com',
        'country' => 'BD',
        'password' => 'secret-password',
        'password_confirmation' => 'secret-password',
        'terms' => true,
        ...$overrides,
    ];
}

it('renders the registration page with the country list', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Auth/Register')
            ->where('countries.BD', 'Bangladesh')
            ->where('countries.US', 'United States')
        );
});

it('registers a photographer and sends a verification email', function () {
    Notification::fake();

    $this->post(route('register.store'), registrationData())->assertRedirect(route('account.dashboard'));

    $user = User::sole();

    expect($user->email)->toBe('ayesha@example.com')
        ->and($user->country)->toBe('BD')
        ->and($user->terms_accepted_at)->not->toBeNull()
        ->and($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->hasRole(Role::Photographer->value))->toBeTrue();

    $this->assertAuthenticatedAs($user);
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('requires the terms to be accepted', function () {
    $this->post(route('register.store'), registrationData(['terms' => false]))
        ->assertSessionHasErrors('terms');

    expect(User::count())->toBe(0);
});

it('rejects an unknown country code', function (string $country) {
    $this->post(route('register.store'), registrationData(['country' => $country]))
        ->assertSessionHasErrors('country');
})->with(['XX', 'bd', 'BGD', '']);

it('rate limits registration attempts', function () {
    foreach (range(1, 3) as $i) {
        $this->post(route('register.store'), registrationData(['email' => "user{$i}@example.com", 'terms' => false]));
    }

    $this->post(route('register.store'), registrationData(['email' => 'user4@example.com']))
        ->assertTooManyRequests();
});

it('requires a valid Turnstile token when Turnstile is enabled', function () {
    config(['services.turnstile.enabled' => true]);
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

    $this->post(route('register.store'), registrationData(['cf-turnstile-response' => 'bad-token']))
        ->assertSessionHasErrors('cf-turnstile-response');

    expect(User::count())->toBe(0);
});

it('registers when the Turnstile token is valid', function () {
    config(['services.turnstile.enabled' => true]);
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);

    $this->post(route('register.store'), registrationData(['cf-turnstile-response' => 'good-token']))
        ->assertSessionHasNoErrors();

    expect(User::count())->toBe(1);
    Http::assertSent(fn ($request) => $request['response'] === 'good-token');
});

it('skips Turnstile entirely when disabled', function () {
    config(['services.turnstile.enabled' => false]);
    Http::fake();

    $this->post(route('register.store'), registrationData())->assertSessionHasNoErrors();

    Http::assertNothingSent();
});
