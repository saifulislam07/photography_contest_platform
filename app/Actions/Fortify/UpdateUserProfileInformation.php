<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

/**
 * Name and email (account settings). Changing the email un-verifies the account
 * and sends a new verification link.
 */
class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
        ])->validateWithBag('updateProfileInformation');

        $email = Str::lower((string) $input['email']);
        $emailChanged = $email !== $user->email;

        $user->forceFill([
            'name' => $input['name'],
            'email' => $email,
            ...($emailChanged ? ['email_verified_at' => null] : []),
        ])->save();

        activity('account')->causedBy($user)->performedOn($user)->event('account_updated')
            ->withProperties(['email_changed' => $emailChanged])
            ->log($emailChanged ? 'Changed name/email (re-verification required)' : 'Changed name');

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }
    }
}
