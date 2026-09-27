<?php

namespace App\Actions\Fortify;

use App\Enums\Role;
use App\Models\User;
use App\Services\TermsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Validate and create a newly registered photographer.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class),
            ],
            'country' => ['required', 'string', Rule::in(array_keys(config('countries')))],
            'password' => $this->passwordRules(),
            'terms' => ['accepted'],
        ], [
            'terms.accepted' => 'You must accept the terms and conditions.',
        ])->validate();

        return DB::transaction(function () use ($input) {
            $user = User::create([
                'name' => $input['name'],
                'email' => Str::lower((string) $input['email']),
                'country' => $input['country'],
                'password' => $input['password'],
                'terms_accepted_at' => now(),
            ]);

            $user->assignRole(Role::Photographer->value);

            // The "accept the terms" checkbox covers every currently published legal text.
            app(TermsService::class)->accept($user, app(TermsService::class)->current()->values());

            return $user;
        });
    }
}
