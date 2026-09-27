<?php

use App\Models\Page;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

it('seeds a fresh install (migrate:fresh --seed), also with a stale permission cache', function () {
    // Warm the permission cache with the roles seeded by beforeEach, then wipe the
    // tables underneath it — like migrate:fresh does to a running app.
    app(PermissionRegistrar::class)->getPermissions();
    Role::query()->delete();
    Permission::query()->delete();

    $this->seed(DatabaseSeeder::class);

    expect(Role::findByName('super-admin')->permissions()->count())->toBeGreaterThan(10)
        ->and(User::where('email', 'test@example.com')->first()?->hasRole('photographer'))->toBeTrue()
        ->and(Page::count())->toBeGreaterThan(0);

    // Running it again is safe for roles and pages.
    $this->seed(RolesAndPermissionsSeeder::class);
    expect(Role::count())->toBe(count(config('roles.roles')));
});
