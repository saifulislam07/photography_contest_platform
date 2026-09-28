<?php

namespace App\Actions\Judging;

use App\Enums\EntryStatus;
use App\Enums\Role;
use App\Mail\TemplateMail;
use App\Models\Edition;
use App\Models\Judge;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Adds a judge to an edition by email. An unknown address gets a new account
 * (role judge) and a link to choose a password; an existing account gets the
 * judge role and a sign-in link. Judges must set up two-factor authentication
 * on first sign-in (RequireTwoFactor middleware).
 */
class InviteJudge
{
    /**
     * @throws ValidationException
     */
    public function handle(Edition $edition, string $email, string $name, ?int $juryMemberId, bool $isChair, ?User $actor): Judge
    {
        $email = Str::lower(trim($email));

        [$judge, $isNew] = DB::transaction(function () use ($edition, $email, $name, $juryMemberId, $isChair) {
            $user = User::query()->where('email', $email)->first();
            $isNew = $user === null;

            if ($user !== null && $user->entries()->where('edition_id', $edition->id)->whereNot('status', EntryStatus::Draft)->exists()) {
                throw ValidationException::withMessages(['email' => __('This person has entries in this edition and cannot judge it.')]);
            }

            if ($user === null) {
                $user = User::query()->forceCreate([
                    'name' => trim($name),
                    'email' => $email,
                    'password' => Str::random(40), // replaced when they choose a password from the invitation
                    'email_verified_at' => now(), // the invitation link goes to this address
                ]);
            }

            $user->assignRole(Role::Judge->value);

            $judge = Judge::query()->firstOrNew(['user_id' => $user->id, 'edition_id' => $edition->id]);
            $judge->fill(['jury_member_id' => $juryMemberId, 'is_chair' => $isChair, 'is_active' => true, 'invited_at' => now()])->save();
            $judge->setRelation('user', $user);

            return [$judge, $isNew];
        });

        $user = $judge->user;

        Mail::to($user)->queue(new TemplateMail('judge.invitation', [
            'name' => $user->name,
            'edition_name' => $edition->name,
            'role' => $isChair ? __('chair of the jury') : __('a member of the jury'),
            'action_url' => $isNew
                ? url(route('password.reset', ['token' => Password::broker()->createToken($user), 'email' => $user->email], false))
                : route('login'),
            'action_label' => $isNew ? __('Choose your password') : __('Sign in'),
        ]));

        activity('judging')->causedBy($actor)->performedOn($judge)->event('judge_invited')
            ->withProperties(['email' => $user->email, 'chair' => $isChair])
            ->log("Invited {$user->email} to judge {$edition->name}");

        return $judge;
    }
}
