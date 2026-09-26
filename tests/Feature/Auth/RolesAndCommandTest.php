<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as RoleModel;

it('seeds every role', function () {
    expect(RoleModel::pluck('name')->sort()->values()->all())
        ->toBe(collect(Role::cases())->map->value->sort()->values()->all());
});

it('maps permissions to roles from the matrix', function () {
    $finance = RoleModel::findByName(Role::Finance->value);
    $manager = RoleModel::findByName(Role::ContestManager->value);

    expect(Permission::count())->toBe(collect(config('roles.permissions'))->flatten()->count())
        ->and(RoleModel::findByName(Role::SuperAdmin->value)->permissions)->toHaveCount(Permission::count())
        ->and($finance->hasPermissionTo('refunds.issue'))->toBeTrue()
        ->and($manager->hasPermissionTo('refunds.issue'))->toBeFalse()
        ->and($manager->hasPermissionTo('editions.force-phase'))->toBeTrue()
        ->and(RoleModel::findByName(Role::Photographer->value)->permissions)->toBeEmpty();
});

it('can be re-seeded without duplicates', function () {
    $count = Permission::count();

    $this->seed(RolesAndPermissionsSeeder::class);

    expect(Permission::count())->toBe($count)->and(RoleModel::count())->toBe(count(Role::cases()));
});

it('creates a super-admin from the console', function () {
    $this->artisan('app:create-super-admin')
        ->expectsQuestion('Name', 'Root Admin')
        ->expectsQuestion('Email', 'Root@Example.com')
        ->expectsQuestion('Password', 'a-strong-password')
        ->assertSuccessful();

    $user = User::sole();

    expect($user->email)->toBe('root@example.com')
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->isSuperAdmin())->toBeTrue()
        ->and($user->hasConfirmedTwoFactor())->toBeFalse();
});
