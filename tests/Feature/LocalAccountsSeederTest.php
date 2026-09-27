<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\LocalAccountsSeeder;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;

it('parses the credentials file format', function () {
    $accounts = LocalAccountsSeeder::parse(<<<'TXT'
        Intro text: with a colon, no role.
        ========++=============================++======
        admin
        ----------------------------
        url : http://localhost:8000/admin
        email : Boss@Example.test
        password : 11111111
        2fa secret : jbsw y3dp ehpk 3pxp
        ========++=============================++======
        judge
        ---
        email : judge@example.test
        password : secret123
        ========++=============================++======
        unknown role
        email : x@example.test
        password : 1
        ========++=============================++======
        TXT);

    expect($accounts)->toHaveCount(2)
        ->and($accounts[0]['role'])->toBe(Role::SuperAdmin)
        ->and($accounts[0]['secret'])->toBe('JBSWY3DPEHPK3PXP')
        ->and($accounts[1]['role'])->toBe(Role::Judge)
        ->and($accounts[1]['secret'])->toBeNull();
});

it('creates every account from the example file, ready to log in', function () {
    $this->seed(LocalAccountsSeeder::class);

    $admin = User::where('email', 'admin@gmail.com')->sole();

    expect($admin->isSuperAdmin())->toBeTrue()
        ->and(Hash::check('11111111', $admin->password))->toBeTrue()
        ->and($admin->hasVerifiedEmail())->toBeTrue()
        ->and($admin->hasConfirmedTwoFactor())->toBeTrue()
        ->and(decrypt($admin->two_factor_secret))->toBe('JBSWY3DPEHPK3PXP')
        ->and(User::where('email', 'photographer@gmail.com')->sole()->hasRole('photographer'))->toBeTrue()
        ->and(User::where('email', 'judge@gmail.com')->sole()->isJudge())->toBeTrue();

    // The admin can log in with the password and the authenticator code.
    $this->post(route('login.store'), ['email' => 'admin@gmail.com', 'password' => '11111111'])->assertRedirect(route('two-factor.login'));
    $this->post(route('two-factor.login.store'), ['code' => (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP')])->assertRedirect(route('admin.dashboard'));

    // Re-running updates instead of duplicating.
    $this->seed(LocalAccountsSeeder::class);
    expect(User::where('email', 'admin@gmail.com')->count())->toBe(1);
});

it('never runs in production', function () {
    $this->app['env'] = 'production';

    expect(fn () => (new LocalAccountsSeeder)->run())->toThrow(RuntimeException::class);
});
