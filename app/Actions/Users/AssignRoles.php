<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Replace a user's roles. Granting or removing a staff role (admin panel access)
 * needs a super-admin, and a super-admin cannot remove their own super-admin role.
 */
class AssignRoles
{
    /**
     * @param  list<Role>  $roles
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $target, array $roles, User $actor): void
    {
        if (! $actor->can('users.assign-roles')) {
            throw new AuthorizationException('You may not assign roles.');
        }

        $before = collect($target->getRoleNames())->sort()->values()->all();
        $after = collect(Role::values($roles))->unique()->sort()->values()->all();
        $changed = array_merge(array_diff($before, $after), array_diff($after, $before));
        $staff = Role::values(Role::staff());

        if (array_intersect($changed, $staff) !== [] && ! $actor->isSuperAdmin()) {
            throw new AuthorizationException('Only a super-admin can grant or remove staff roles.');
        }

        if ($target->is($actor) && in_array(Role::SuperAdmin->value, $before, true) && ! in_array(Role::SuperAdmin->value, $after, true)) {
            throw ValidationException::withMessages(['roles' => 'You cannot remove your own super-admin role.']);
        }

        if ($changed === []) {
            return;
        }

        $target->syncRoles($after);

        activity('users')
            ->performedOn($target)
            ->causedBy($actor)
            ->event('roles')
            ->withProperties(['old' => $before, 'new' => $after])
            ->log("Changed roles of {$target->email}");
    }
}
