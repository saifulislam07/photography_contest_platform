<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;

/**
 * Support staff "log in as" an entrant to see what they see. The staff id is
 * kept in the session; every activity logged meanwhile carries it
 * (impersonator_id), and the whole session is bracketed by start/stop entries.
 * Staff accounts can never be impersonated.
 */
class Impersonation
{
    public const SESSION_KEY = 'impersonator_id';

    /**
     * @throws AuthorizationException
     */
    public function start(User $actor, User $target): void
    {
        if (! $actor->can('users.impersonate')) {
            throw new AuthorizationException('You may not impersonate users.');
        }

        if ($this->active()) {
            throw new AuthorizationException('Stop the current impersonation first.');
        }

        if ($target->is($actor) || $target->isStaff()) {
            throw new AuthorizationException('Staff accounts cannot be impersonated.');
        }

        if ($target->blocked_at !== null) {
            throw new AuthorizationException('Blocked accounts cannot be impersonated.');
        }

        activity('impersonation')->performedOn($target)->causedBy($actor)->event('started')
            ->log("{$actor->email} started impersonating {$target->email}");

        Auth::guard('web')->login($target);
        session()->regenerate();
        session()->put(self::SESSION_KEY, $actor->id);
    }

    /**
     * Back to the staff account. Returns it (null when nobody was impersonating).
     */
    public function stop(): ?User
    {
        $impersonator = $this->impersonator();
        $target = Auth::user();

        session()->forget(self::SESSION_KEY);

        if ($impersonator === null) {
            return null;
        }

        activity('impersonation')->performedOn($target)->causedBy($impersonator)->event('stopped')
            ->log("{$impersonator->email} stopped impersonating ".($target->email ?? 'a user'));

        Auth::guard('web')->login($impersonator);
        session()->regenerate();

        return $impersonator;
    }

    public function active(): bool
    {
        return session()->has(self::SESSION_KEY);
    }

    public function impersonator(): ?User
    {
        $id = session(self::SESSION_KEY);

        return $id ? User::query()->find($id) : null;
    }
}
