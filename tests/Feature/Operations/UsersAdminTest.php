<?php

use App\Enums\Role;
use App\Models\User;
use App\Notifications\VerifyEmail;
use App\Services\Impersonation;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

require_once __DIR__.'/OperationsTestSupport.php';

it('searches and filters users', function () {
    $support = opsStaff(Role::Support);
    User::factory()->withRole(Role::Photographer)->create(['name' => 'Rafiq Uddin', 'email' => 'rafiq@example.com', 'country' => 'BD']);
    User::factory()->withRole(Role::Photographer)->create(['name' => 'Jane Doe', 'email' => 'jane@example.com', 'country' => 'GB']);

    $this->actingAs($support)->get(route('admin.users.index', ['q' => 'rafiq']))
        ->assertOk()->assertSee('rafiq@example.com')->assertDontSee('jane@example.com');

    $this->actingAs($support)->get(route('admin.users.index', ['country' => 'gb']))
        ->assertSee('jane@example.com')->assertDontSee('rafiq@example.com');

    $this->actingAs($support)->get(route('admin.users.show', User::query()->where('email', 'jane@example.com')->sole()))
        ->assertOk()->assertSee('Log in as user');
});

it('lets only a super-admin grant or remove staff roles', function () {
    $target = User::factory()->withRole(Role::Photographer)->create();
    $delegate = opsStaff(Role::Support);
    $delegate->givePermissionTo('users.assign-roles');

    $this->actingAs($delegate)->put(route('admin.users.roles', $target), ['roles' => ['photographer', 'finance']])->assertForbidden();
    $this->actingAs($delegate)->put(route('admin.users.roles', $target), ['roles' => ['photographer', 'judge']])->assertRedirect();
    expect($target->fresh()->hasRole('judge'))->toBeTrue();

    $this->actingAs(opsStaff(Role::ContestManager))->put(route('admin.users.roles', $target), ['roles' => ['photographer']])->assertForbidden();

    $admin = opsStaff(Role::SuperAdmin);
    $this->actingAs($admin)->put(route('admin.users.roles', $target), ['roles' => ['finance']])->assertRedirect();
    expect($target->fresh()->getRoleNames()->all())->toBe(['finance']);

    $this->actingAs($admin)->put(route('admin.users.roles', $admin), ['roles' => ['support']])->assertSessionHasErrors('roles');
    expect($admin->fresh()->isSuperAdmin())->toBeTrue();

    expect(Activity::query()->where('event', 'roles')->count())->toBe(2);
});

it('blocks a user: signed out on the next request and unable to log in', function () {
    $user = User::factory()->withRole(Role::Photographer)->create(['email' => 'spam@example.com']);

    $this->actingAs(opsStaff(Role::Support))
        ->post(route('admin.users.block', $user), ['reason' => 'Fake entries'])
        ->assertRedirect();

    expect($user->fresh()->blocked_at)->not->toBeNull();

    $this->actingAs($user->fresh())->get(route('account.dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();

    $this->post('/login', ['email' => 'spam@example.com', 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->actingAs(opsStaff(Role::Support))->delete(route('admin.users.unblock', $user))->assertRedirect();
    expect($user->fresh()->blocked_at)->toBeNull();
});

it('does not let support block staff, or anyone block a super-admin or themselves', function () {
    $support = opsStaff(Role::Support);

    $this->actingAs($support)->post(route('admin.users.block', opsStaff(Role::Finance)), ['reason' => 'x'])->assertForbidden();
    $this->actingAs($support)->post(route('admin.users.block', $support), ['reason' => 'x'])->assertSessionHasErrors('reason');

    $admin = opsStaff(Role::SuperAdmin);
    $this->actingAs($admin)->post(route('admin.users.block', opsStaff(Role::SuperAdmin)), ['reason' => 'x'])->assertForbidden();
    $this->actingAs($admin)->post(route('admin.users.block', opsStaff(Role::Finance)), ['reason' => 'Left the team'])->assertRedirect();

    $this->actingAs(opsStaff(Role::Finance))->post(route('admin.users.block', User::factory()->create()), ['reason' => 'x'])->assertForbidden();
});

it('resends the verification email', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $this->actingAs(opsStaff(Role::Support))->post(route('admin.users.verification', $user))->assertRedirect();

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('impersonates an entrant with a banner and full logging, then returns', function () {
    $support = opsStaff(Role::Support);
    $user = User::factory()->withRole(Role::Photographer)->create(['name' => 'Nadia Islam']);

    $this->actingAs($support)->post(route('admin.users.impersonate', $user))->assertRedirect(route('account.dashboard'));

    $this->assertAuthenticatedAs($user);
    expect(session(Impersonation::SESSION_KEY))->toBe($support->id);

    $this->get(route('account.settings'))->assertInertia(fn (Assert $page) => $page
        ->where('impersonation.by', $support->name)
        ->where('impersonation.stopUrl', route('impersonation.stop')));

    // Something logged while impersonating records the real person.
    $this->put(route('account.settings.notifications'), ['marketing' => true, 'reminders' => true, 'results' => false])->assertRedirect();
    $logged = Activity::query()->where('causer_id', $user->id)->latest('id')->first();
    expect($logged?->properties['impersonator_id'] ?? null)->toBe($support->id);

    $this->post(route('impersonation.stop'))->assertRedirect(route('admin.users.show', $user));
    $this->assertAuthenticatedAs($support);
    expect(session()->has(Impersonation::SESSION_KEY))->toBeFalse();

    expect(Activity::query()->where('log_name', 'impersonation')->pluck('event')->all())->toBe(['started', 'stopped']);
});

it('never impersonates staff and only lets permitted roles impersonate', function () {
    $support = opsStaff(Role::Support);

    foreach ([Role::SuperAdmin, Role::Finance, Role::Support] as $role) {
        $this->actingAs($support)->post(route('admin.users.impersonate', opsStaff($role)))->assertForbidden();
    }

    $photographer = User::factory()->withRole(Role::Photographer)->create();
    $this->actingAs(opsStaff(Role::ContestManager))->post(route('admin.users.impersonate', $photographer))->assertForbidden();

    $blocked = User::factory()->withRole(Role::Photographer)->create(['blocked_at' => now()]);
    $this->actingAs($support)->post(route('admin.users.impersonate', $blocked))->assertForbidden();

    $this->assertAuthenticatedAs($support);
});

it('refuses to stop an impersonation that never started', function () {
    $this->actingAs(User::factory()->create())->post(route('impersonation.stop'))->assertForbidden();
});
