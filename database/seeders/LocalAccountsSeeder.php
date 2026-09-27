<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Login accounts for local development, read from credentials.txt in the project
 * root (not committed; credentials.example.txt is the template). One block per
 * account between "=====" lines:
 *
 *   super admin              ← role: super admin, contest manager, finance, support, judge, photographer
 *   url : …                  ← informational
 *   email : admin@gmail.com
 *   password : 11111111
 *   2fa secret : JBSWY3…     ← optional; pre-confirms two-factor login with this key
 *
 * Accounts are created or updated by email, so re-running is safe.
 */
class LocalAccountsSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('LocalAccountsSeeder must never run in production.');
        }

        $path = collect([base_path('credentials.txt'), base_path('credentials.example.txt')])->first(fn (string $file) => File::exists($file));

        if ($path === null) {
            $this->command->warn('No credentials.txt found: no local accounts created.');

            return;
        }

        $rows = [];
        foreach (self::parse(File::get($path)) as $account) {
            $user = User::query()->firstOrNew(['email' => Str::lower($account['email'])]);
            $user->forceFill([
                'name' => $user->name ?: Str::headline($account['role']->value),
                'password' => $account['password'],
                'email_verified_at' => $user->email_verified_at ?? now(),
                'country' => $user->country ?? 'BD',
                'terms_accepted_at' => $user->terms_accepted_at ?? now(),
            ]);

            if ($account['secret'] !== null) {
                $user->forceFill([
                    'two_factor_secret' => encrypt($account['secret']),
                    'two_factor_recovery_codes' => encrypt(json_encode(collect(range(1, 8))->map(fn () => Str::random(10).'-'.Str::random(10))->all())),
                    'two_factor_confirmed_at' => now(),
                ]);
            }

            $user->save();
            $user->syncRoles([$account['role']->value]);

            $rows[] = [$account['role']->label(), $user->email, $account['password'], $account['secret'] ? '2FA: '.$account['secret'] : '—'];
        }

        $this->command->table(['Role', 'Email', 'Password', 'Two-factor'], $rows);
    }

    /**
     * @return list<array{role: Role, email: string, password: string, secret: string|null}>
     */
    public static function parse(string $contents): array
    {
        $accounts = [];

        foreach (preg_split('/^=+.*$/m', $contents) ?: [] as $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), fn (string $line) => $line !== '' && ! str_starts_with($line, '---')));
            if ($lines === []) {
                continue;
            }

            $fields = [];
            foreach ($lines as $line) {
                if (preg_match('/^([a-z0-9 ]+?)\s*:\s*(.*)$/i', $line, $match)) {
                    $fields[Str::lower(trim($match[1]))] = trim($match[2]);
                }
            }

            $role = self::role($lines[0]);

            // Blocks without a known role or an email (e.g. the file's intro text) are skipped.
            if ($role === null || blank($fields['email'] ?? null) || blank($fields['password'] ?? null)) {
                continue;
            }

            $accounts[] = [
                'role' => $role,
                'email' => $fields['email'],
                'password' => $fields['password'],
                'secret' => filled($fields['2fa secret'] ?? null) ? strtoupper(str_replace(' ', '', $fields['2fa secret'])) : null,
            ];
        }

        return $accounts;
    }

    private static function role(string $label): ?Role
    {
        $slug = Str::slug($label);

        return match ($slug) {
            'admin', 'super-admin', 'superadmin' => Role::SuperAdmin,
            'manager', 'contest-manager' => Role::ContestManager,
            default => Role::tryFrom($slug),
        };
    }
}
