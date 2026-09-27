<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use PragmaRX\Google2FA\Google2FA;

/**
 * LOCAL ONLY: prints the current two-factor code of an account, to compare with
 * the authenticator app or to log in without it during development.
 */
#[Signature('app:2fa-code {email : The account email}')]
#[Description('Show the current two-factor login code of an account (local environment only)')]
class TwoFactorCode extends Command
{
    public function handle(): int
    {
        if (! $this->laravel->environment('local', 'testing')) {
            $this->error('This command only works in the local environment.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', strtolower((string) $this->argument('email')))->first();

        if ($user === null || $user->two_factor_secret === null) {
            $this->error('No account with two-factor authentication found for that email.');

            return self::FAILURE;
        }

        $secret = decrypt($user->two_factor_secret);
        $google2fa = new Google2FA;
        $secondsLeft = 30 - (time() % 30);

        $this->line("Key:  {$secret}");
        $this->line('Code: <info>'.$google2fa->getCurrentOtp($secret)."</info>  (valid for {$secondsLeft} more seconds)");

        if ($user->two_factor_confirmed_at === null) {
            $this->warn('Two-factor setup is not finished yet: enter this code on the setup page.');
        }

        return self::SUCCESS;
    }
}
