<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Activitylog\Models\Activity;

it('renders the login page', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Auth/Login')->where('turnstileRequired', false));
});

it('logs a user in and records the activity', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('account.dashboard'));

    $this->assertAuthenticatedAs($user);
    // Exactly once: guards against the subscriber being registered twice (explicit + discovery).
    expect(Activity::where('event', 'login')->where('causer_id', $user->id)->count())->toBe(1);
});

it('sends staff to the admin after login', function () {
    $admin = User::factory()->withRole(Role::SuperAdmin)->withTwoFactor()->create();

    // Staff with 2FA go through the challenge first; its success lands in the admin.
    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    $code = (new Google2FA)->getCurrentOtp(decrypt($admin->two_factor_secret));
    $this->post(route('two-factor.login.store'), ['code' => $code])->assertRedirect(route('admin.dashboard'));
});

it('sends new staff without 2FA to the admin, which then asks for 2FA setup', function () {
    $admin = User::factory()->withRole(Role::SuperAdmin)->create();

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
        ->assertRedirect(route('admin.dashboard'));
});

it('makes the Inertia login form do a full page load into the admin', function () {
    $admin = User::factory()->withRole(Role::SuperAdmin)->create();

    $this->withHeaders(['X-Inertia' => 'true'])
        ->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('admin.dashboard'));
});

it('keeps the page a user was heading to', function () {
    $admin = User::factory()->withRole(Role::SuperAdmin)->create();

    $this->withSession(['url.intended' => route('prizes')])
        ->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
        ->assertRedirect(route('prizes'));
});

it('rejects a wrong password and logs the failed attempt', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(Activity::where('event', 'login_failed')->exists())->toBeTrue();
});

it('logs a user out and records the activity', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('logout'))->assertRedirect('/');

    $this->assertGuest();
    expect(Activity::where('event', 'logout')->where('causer_id', $user->id)->exists())->toBeTrue();
});

it('requires Turnstile on login only after three failed attempts', function () {
    config(['services.turnstile.enabled' => true]);
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);
    $user = User::factory()->create();

    foreach (range(1, 3) as $ignored) {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong'])
            ->assertSessionHasErrors('email')
            ->assertSessionDoesntHaveErrors('cf-turnstile-response');
    }

    Http::assertNothingSent();

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('turnstileRequired', true));

    // Even the right password is refused without a valid challenge now.
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('cf-turnstile-response');

    $this->assertGuest();
});

it('throttles repeated login attempts', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $ignored) {
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong']);
    }

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong'])
        ->assertTooManyRequests();
});

it('protects the forgot-password form with Turnstile', function () {
    config(['services.turnstile.enabled' => true]);
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false])]);

    $this->post(route('password.email'), ['email' => 'someone@example.com'])
        ->assertSessionHasErrors('cf-turnstile-response');
});
