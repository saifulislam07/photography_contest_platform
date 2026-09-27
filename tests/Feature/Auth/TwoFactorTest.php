<?php

use App\Enums\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Activitylog\Models\Activity;

it('asks for the password before showing the setup page', function () {
    $user = User::factory()->withRole(Role::Support)->create();

    $this->actingAs($user)->get(route('two-factor.setup'))->assertRedirect(route('password.confirm'));
});

it('walks staff through enabling and confirming 2FA, then lets them in', function () {
    $user = User::factory()->withRole(Role::Support)->create();
    $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

    $this->get(route('two-factor.setup'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('Auth/TwoFactorSetup')
            ->where('required', true)
            ->where('enabled', false)
        );

    $this->post(route('two-factor.enable'))->assertRedirect();

    $this->get(route('two-factor.setup'))
        ->assertInertia(fn (Assert $page) => $page->where('enabled', true)->where('confirmed', false)->whereType('qrCodeSvg', 'string'));

    $this->post(route('two-factor.confirm'), ['code' => '000000'])
        ->assertSessionHasErrorsIn('confirmTwoFactorAuthentication', 'code');

    $code = (new Google2FA)->getCurrentOtp(decrypt($user->fresh()->two_factor_secret));
    $this->post(route('two-factor.confirm'), ['code' => $code])->assertSessionHasNoErrors();

    // "Continue" leads staff into the admin, not the home page.
    $this->get(route('two-factor.setup'))->assertInertia(fn (Assert $page) => $page->where('continueUrl', route('admin.dashboard')));

    expect($user->fresh()->hasConfirmedTwoFactor())->toBeTrue()
        ->and(Activity::where('event', 'two_factor_confirmed')->where('causer_id', $user->id)->exists())->toBeTrue();

    $this->get('/admin')->assertOk();
});

it('challenges users with 2FA at login', function () {
    $user = User::factory()->withRole(Role::Finance)->withTwoFactor()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    $this->assertGuest();

    $code = (new Google2FA)->getCurrentOtp(decrypt($user->two_factor_secret));

    $this->post(route('two-factor.login.store'), ['code' => $code])->assertRedirect(route('account.dashboard'));

    $this->assertAuthenticatedAs($user);
});

it('logs a failed 2FA challenge', function () {
    $user = User::factory()->withTwoFactor()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('two-factor.login.store'), ['code' => '000000'])->assertSessionHasErrors('code');

    $this->assertGuest();
    expect(Activity::where('event', 'two_factor_failed')->exists())->toBeTrue();
});
