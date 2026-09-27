<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->user = User::factory()->create(['name' => 'Old Name', 'email' => 'old@example.com']);
});

it('shows the settings page with defaults', function () {
    $this->actingAs($this->user)
        ->get(route('account.settings'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('User/Settings')
            ->where('account.email', 'old@example.com')
            ->where('notifications', ['marketing' => false, 'reminders' => true, 'results' => true])
            ->where('twoFactor', ['enabled' => false, 'required' => false]));
});

it('changes the name without touching verification', function () {
    Notification::fake();

    $this->actingAs($this->user)
        ->put(route('user-profile-information.update'), ['name' => 'New Name', 'email' => 'old@example.com'])
        ->assertSessionHasNoErrors();

    $user = $this->user->fresh();
    expect($user->name)->toBe('New Name')->and($user->hasVerifiedEmail())->toBeTrue();
    Notification::assertNothingSent();
});

it('requires re-verification when the email changes', function () {
    Notification::fake();

    $this->actingAs($this->user)
        ->put(route('user-profile-information.update'), ['name' => 'Old Name', 'email' => 'New@Example.com'])
        ->assertSessionHasNoErrors();

    $user = $this->user->fresh();

    expect($user->email)->toBe('new@example.com')
        ->and($user->hasVerifiedEmail())->toBeFalse()
        ->and(Activity::where('event', 'account_updated')->where('causer_id', $user->id)->exists())->toBeTrue();
    Notification::assertSentTo($user, VerifyEmail::class);
});

it('rejects an email that belongs to someone else', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->actingAs($this->user)
        ->put(route('user-profile-information.update'), ['name' => 'X', 'email' => 'taken@example.com'])
        ->assertSessionHasErrorsIn('updateProfileInformation', 'email');
});

it('changes the password only with the current password', function () {
    $this->actingAs($this->user)
        ->put(route('user-password.update'), ['current_password' => 'wrong', 'password' => 'new-secret-pass', 'password_confirmation' => 'new-secret-pass'])
        ->assertSessionHasErrorsIn('updatePassword', 'current_password');

    $this->actingAs($this->user)
        ->put(route('user-password.update'), ['current_password' => 'password', 'password' => 'new-secret-pass', 'password_confirmation' => 'new-secret-pass'])
        ->assertSessionHasNoErrors();

    expect(Hash::check('new-secret-pass', $this->user->fresh()->password))->toBeTrue()
        ->and(Activity::where('event', 'password_changed')->exists())->toBeTrue();
});

it('saves notification preferences', function () {
    $this->actingAs($this->user)
        ->put(route('account.settings.notifications'), ['marketing' => true, 'reminders' => false, 'results' => true, 'evil' => true])
        ->assertSessionHasNoErrors();

    $user = $this->user->fresh();

    expect($user->notificationPreferences())->toBe(['marketing' => true, 'reminders' => false, 'results' => true])
        ->and($user->notification_preferences)->not->toHaveKey('evil')
        ->and($user->wantsNotification('reminders'))->toBeFalse()
        ->and(Activity::where('event', 'notifications_updated')->exists())->toBeTrue();
});

it('requires every preference to be sent', function () {
    $this->actingAs($this->user)
        ->put(route('account.settings.notifications'), ['marketing' => true])
        ->assertSessionHasErrors(['reminders', 'results']);
});

it('lets photographers turn off 2FA but not staff', function () {
    $photographer = User::factory()->withRole(Role::Photographer)->withTwoFactor()->create();
    $this->actingAs($photographer)->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('two-factor.disable'))
        ->assertRedirect();
    expect($photographer->fresh()->hasConfirmedTwoFactor())->toBeFalse();

    $staff = User::factory()->withRole(Role::Support)->withTwoFactor()->create();
    $this->actingAs($staff)->withSession(['auth.password_confirmed_at' => time()])
        ->delete(route('two-factor.disable'))
        ->assertForbidden();
    expect($staff->fresh()->hasConfirmedTwoFactor())->toBeTrue();
});
