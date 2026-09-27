<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Seeds every permission and role from config/roles.php. Idempotent: safe to
 * re-run after editing the matrix (role permissions are synced, not appended).
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        /** @var array<string, list<string>> $areas */
        $areas = config('roles.permissions');

        $all = collect($areas)
            ->flatMap(fn (array $actions, string $area) => array_map(fn (string $action) => "{$area}.{$action}", $actions))
            ->values();

        $all->each(fn (string $name) => Permission::findOrCreate($name, 'web'));

        // The registrar keeps the permission list in memory and normally refreshes it
        // through model events, which seeders may switch off (WithoutModelEvents).
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        /** @var array<string, list<string>> $roles */
        $roles = config('roles.roles');

        foreach ($roles as $roleName => $patterns) {
            $permissions = $all->filter(
                fn (string $permission) => collect($patterns)->contains(fn (string $pattern) => Str::is($pattern, $permission))
            );

            Role::findOrCreate($roleName, 'web')->syncPermissions($permissions->all());
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
