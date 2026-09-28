<?php

namespace App\Actions\Users;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Block or unblock an account. A blocked user cannot log in and is signed out
 * on their next request (App\Http\Middleware\EnsureNotBlocked). Only a
 * super-admin may block staff; nobody can block a super-admin or themselves.
 */
class BlockUser
{
    /**
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $target, User $actor, bool $block, ?string $reason = null): void
    {
        if (! $actor->can('users.block')) {
            throw new AuthorizationException('You may not block users.');
        }

        if ($block) {
            if ($target->is($actor)) {
                throw ValidationException::withMessages(['reason' => 'You cannot block your own account.']);
            }

            if ($target->isSuperAdmin() || ($target->isStaff() && ! $actor->isSuperAdmin())) {
                throw new AuthorizationException('Only a super-admin can block staff, and super-admins cannot be blocked.');
            }

            if (trim((string) $reason) === '') {
                throw ValidationException::withMessages(['reason' => 'Give a reason for blocking.']);
            }
        }

        $target->forceFill([
            'blocked_at' => $block ? now() : null,
            'blocked_reason' => $block ? mb_substr(trim((string) $reason), 0, 500) : null,
        ])->save();

        activity('users')
            ->performedOn($target)
            ->causedBy($actor)
            ->event($block ? 'blocked' : 'unblocked')
            ->withProperties(array_filter(['reason' => $block ? $reason : null]))
            ->log($block ? "Blocked {$target->email}" : "Unblocked {$target->email}");
    }
}
