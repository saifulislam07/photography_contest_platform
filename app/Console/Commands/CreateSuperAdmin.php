<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('app:create-super-admin')]
#[Description('Create a super-admin account (asks for name, email and password)')]
class CreateSuperAdmin extends Command
{
    public function handle(): int
    {
        $name = text(label: 'Name', required: true);

        $email = Str::lower(text(
            label: 'Email',
            required: true,
            validate: fn (string $value) => $this->firstError(['email' => $value], ['email' => ['email', 'unique:users,email']]),
        ));

        $password = password(
            label: 'Password',
            required: true,
            validate: fn (string $value) => $this->firstError(['password' => $value], ['password' => [Password::defaults()]]),
        );

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'terms_accepted_at' => now(),
        ]);

        $user->markEmailAsVerified();
        $user->assignRole(Role::SuperAdmin->value);

        activity('auth')->performedOn($user)->event('super_admin_created')->log('Super-admin created from the console');

        $this->info("Super-admin {$email} created. Two-factor setup is required on first login.");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, string>  $data
     * @param  array<string, mixed>  $rules
     */
    private function firstError(array $data, array $rules): ?string
    {
        $validator = Validator::make($data, $rules);

        return $validator->fails() ? $validator->errors()->first() : null;
    }
}
