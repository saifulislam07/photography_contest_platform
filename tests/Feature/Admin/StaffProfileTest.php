<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

function profileStaff(Role $role = Role::SuperAdmin): User
{
    return User::factory()->withRole($role)->withTwoFactor()->create();
}

it('sends staff from the photographer panel to the admin', function () {
    $this->actingAs(profileStaff())->get(route('account.dashboard'))->assertRedirect(route('admin.dashboard'));
    $this->get(route('account.profile'))->assertRedirect(route('admin.dashboard'));
    $this->get(route('account.settings'))->assertRedirect(route('admin.dashboard'));
});

it('keeps the photographer panel for staff who are also photographers', function () {
    $user = profileStaff();
    $user->assignRole(Role::Photographer->value);

    expect($user->usesPhotographerPanel())->toBeTrue();
});

it('shares whether the user gets the photographer panel', function () {
    $this->actingAs(profileStaff())->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('auth.isStaff', true)->where('auth.isPhotographer', false));

    $this->actingAs(User::factory()->withRole(Role::Photographer)->create())->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('auth.isStaff', false)->where('auth.isPhotographer', true));
});

it('shows the staff profile page in the admin', function () {
    $admin = profileStaff();

    $this->actingAs($admin)->get(route('admin.profile'))
        ->assertOk()
        ->assertSee($admin->email)
        ->assertSee('Show recovery codes')
        ->assertSee('Super Admin');
});

it('lets staff change their name and password from the admin profile', function () {
    $admin = profileStaff();

    $this->actingAs($admin)->from(route('admin.profile'))
        ->put(route('user-profile-information.update'), ['name' => 'Rana Admin', 'email' => $admin->email])
        ->assertRedirect(route('admin.profile'));

    // A wrong current password shows Fortify's error on the admin form.
    $this->followingRedirects()->from(route('admin.profile'))
        ->put(route('user-password.update'), ['current_password' => 'wrong', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
        ->assertSee('does not match your current password');

    $this->from(route('admin.profile'))
        ->put(route('user-password.update'), ['current_password' => 'password', 'password' => 'new-password-1', 'password_confirmation' => 'new-password-1'])
        ->assertSessionHasNoErrors();

    $admin->refresh();
    expect($admin->name)->toBe('Rana Admin')->and(Hash::check('new-password-1', $admin->password))->toBeTrue();
    $this->get(route('admin.profile'))->assertSee('Password changed.');
});

it('asks for the password before showing recovery codes', function () {
    $admin = profileStaff();

    $this->actingAs($admin)->get(route('admin.profile.recovery-codes'))->assertRedirect(route('password.confirm'));

    $this->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('admin.profile.recovery-codes'))
        ->assertOk()
        ->assertSee($admin->recoveryCodes()[0]);
});

it('returns to the Blade page after confirming the password from the Inertia form', function () {
    $admin = profileStaff();

    $this->actingAs($admin)->get(route('admin.profile.recovery-codes'));

    $this->withHeaders(['X-Inertia' => 'true'])
        ->post(route('password.confirm.store'), ['password' => 'password'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', route('admin.profile.recovery-codes'));
});
