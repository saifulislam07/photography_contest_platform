<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use App\Services\TermsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Creates (or removes) the photographer accounts the k6 scripts in tests/load log in with.
 * Never runs in production. See tests/load/README.md.
 */
class PrepareLoadTest extends Command
{
    public const EMAIL_DOMAIN = 'loadtest.invalid';

    protected $signature = 'loadtest:prepare
        {--users=200 : Number of accounts (loadtest-1@… to loadtest-N@…)}
        {--password= : Their password (required)}
        {--remove : Delete the load-test accounts and everything they created}';

    protected $description = 'Create the verified photographer accounts used by the k6 load tests (not in production)';

    public function handle(TermsService $terms): int
    {
        if ($this->laravel->isProduction()) {
            $this->error('Load-test accounts are never created in production. Use staging.');

            return self::FAILURE;
        }

        if ($this->option('remove')) {
            $count = 0;
            User::query()->where('email', 'like', '%@'.self::EMAIL_DOMAIN)->eachById(function (User $user) use (&$count) {
                // Orders keep their invoices and refunds (restricted foreign keys); on staging they go too.
                DB::transaction(function () use ($user) {
                    $orders = DB::table('orders')->where('user_id', $user->id)->pluck('id');
                    DB::table('invoices')->whereIn('order_id', $orders)->delete();
                    DB::table('refunds')->whereIn('order_id', $orders)->delete();
                    DB::table('orders')->whereIn('id', $orders)->delete();
                    $user->delete();
                });
                $count++;
            });
            $this->info("Removed {$count} load-test accounts.");

            return self::SUCCESS;
        }

        $password = (string) $this->option('password');
        if (strlen($password) < 12) {
            $this->error('Give --password (at least 12 characters); the k6 scripts read it from LOADTEST_PASSWORD.');

            return self::FAILURE;
        }

        $hash = Hash::make($password);
        $current = $terms->current();
        $total = max(1, (int) $this->option('users'));

        $this->withProgressBar(range(1, $total), function (int $n) use ($hash, $current, $terms) {
            $user = User::query()->firstOrCreate(
                ['email' => "loadtest-{$n}@".self::EMAIL_DOMAIN],
                ['name' => "Load Test {$n}", 'password' => $hash, 'country' => $n % 2 ? 'BD' : 'US'],
            );

            $user->forceFill([
                'password' => $hash,
                'email_verified_at' => $user->email_verified_at ?? now(),
                'terms_accepted_at' => $user->terms_accepted_at ?? now(),
            ])->save();

            // Entering needs a date of birth; adults skip the guardian consent step.
            $profile = $user->profileOrCreate();
            $profile->date_of_birth ??= now()->subYears(30)->startOfYear();
            $profile->save();

            if (! $user->hasRole(Role::Photographer->value)) {
                $user->assignRole(Role::Photographer->value);
            }

            if ($terms->pendingFor($user)->isNotEmpty()) {
                $terms->accept($user, $current);
            }
        });

        $this->newLine();
        $this->info("{$total} accounts ready: loadtest-1@".self::EMAIL_DOMAIN.' … loadtest-'.$total.'@'.self::EMAIL_DOMAIN);

        return self::SUCCESS;
    }
}
