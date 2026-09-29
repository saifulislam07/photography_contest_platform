<?php

namespace App\Actions\Sponsors;

use App\Enums\Role;
use App\Mail\TemplateMail;
use App\Models\Sponsor;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Gives a sponsor's contact a login that sees only that sponsor's report
 * (role sponsor-viewer). An unknown address gets an account and a link to
 * choose a password.
 */
class InviteSponsorViewer
{
    /**
     * @throws ValidationException
     */
    public function handle(Sponsor $sponsor, string $email, string $name, ?User $actor): User
    {
        $email = Str::lower(trim($email));

        [$user, $isNew] = DB::transaction(function () use ($sponsor, $email, $name) {
            $user = User::query()->where('email', $email)->first();

            if ($user !== null && ($user->isStaff() || $user->isJudge())) {
                throw ValidationException::withMessages(['email' => __('This address belongs to a staff member or judge. Use a separate address for the sponsor.')]);
            }

            if ($user !== null && $user->sponsor_id !== null && $user->sponsor_id !== $sponsor->id) {
                throw ValidationException::withMessages(['email' => __('This address already has access to another sponsor.')]);
            }

            $isNew = $user === null;
            $user ??= User::query()->forceCreate([
                'name' => trim($name),
                'email' => $email,
                'password' => Str::random(40), // replaced from the invitation link
                'email_verified_at' => now(),
            ]);

            $user->forceFill(['sponsor_id' => $sponsor->id])->save();
            $user->assignRole(Role::SponsorViewer->value);

            return [$user, $isNew];
        });

        Mail::to($user)->queue(new TemplateMail('sponsor.invitation', [
            'name' => $user->name,
            'sponsor_name' => $sponsor->name,
            'action_url' => $isNew
                ? url(route('password.reset', ['token' => Password::broker()->createToken($user), 'email' => $user->email], false))
                : route('login'),
            'action_label' => $isNew ? __('Choose your password') : __('Sign in'),
        ]));

        activity('sponsors')->causedBy($actor)->performedOn($sponsor)->event('viewer_invited')
            ->withProperties(['email' => $user->email])->log("Report access for {$user->email}");

        return $user;
    }
}
