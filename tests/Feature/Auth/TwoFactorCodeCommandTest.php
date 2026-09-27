<?php

use App\Enums\Role;
use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

it('prints the current two-factor code of an account', function () {
    $user = User::factory()->withRole(Role::SuperAdmin)->withTwoFactor()->create();
    $code = (new Google2FA)->getCurrentOtp(decrypt($user->two_factor_secret));

    $this->artisan('app:2fa-code', ['email' => strtoupper($user->email)])
        ->expectsOutputToContain($code)
        ->assertSuccessful();
});

it('fails for accounts without two-factor', function () {
    $user = User::factory()->create();

    $this->artisan('app:2fa-code', ['email' => $user->email])->assertFailed();
});
