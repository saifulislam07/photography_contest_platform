<?php

use App\Enums\Role;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

it('redirects guests to login', function (string $url) {
    $this->get($url)->assertRedirect(route('login'));
})->with(['/admin', '/judge']);

it('forbids photographers from the admin and judge areas', function (string $url) {
    $photographer = User::factory()->withRole(Role::Photographer)->create();

    $this->actingAs($photographer)->get($url)->assertForbidden();
})->with(['/admin', '/judge']);

it('forbids sponsor viewers from the admin area', function () {
    $user = User::factory()->withRole(Role::SponsorViewer)->withTwoFactor()->create();

    $this->actingAs($user)->get('/admin')->assertForbidden();
});

it('lets every staff role with 2FA into the admin area', function (Role $role) {
    $user = User::factory()->withRole($role)->withTwoFactor()->create();

    $this->actingAs($user)->get('/admin')->assertOk()->assertViewIs('admin::dashboard.index');
})->with(fn () => Role::staff());

it('sends staff without 2FA to the setup page', function (Role $role) {
    $user = User::factory()->withRole($role)->create();

    $this->actingAs($user)->get('/admin')->assertRedirect(route('two-factor.setup'));
})->with(fn () => Role::staff());

it('sends judges without 2FA to the setup page', function () {
    $judge = User::factory()->withRole(Role::Judge)->create();

    $this->actingAs($judge)->get('/judge')->assertRedirect(route('two-factor.setup'));
});

it('lets judges with 2FA into the judge area but not the admin area', function () {
    $judge = User::factory()->withRole(Role::Judge)->withTwoFactor()->create();

    $this->actingAs($judge)->get('/judge')->assertOk();
    $this->actingAs($judge)->get('/admin')->assertForbidden();
});

it('lets super-admins into the judge area', function () {
    $admin = User::factory()->withRole(Role::SuperAdmin)->withTwoFactor()->create();

    $this->actingAs($admin)->get('/judge')->assertOk();
});

it('requires a verified email for staff areas', function () {
    $user = User::factory()->unverified()->withRole(Role::ContestManager)->withTwoFactor()->create();

    $this->actingAs($user)->get('/admin')->assertRedirect(route('verification.notice'));
});

it('does not require 2FA for photographers', function () {
    $photographer = User::factory()->withRole(Role::Photographer)->create();

    $this->actingAs($photographer)->get('/')->assertOk();
});

it('lets super-admins pass any gate', function () {
    $admin = User::factory()->withRole(Role::SuperAdmin)->create();
    $manager = User::factory()->withRole(Role::ContestManager)->create();

    expect(Gate::forUser($admin)->allows('refunds.issue'))->toBeTrue()
        ->and(Gate::forUser($manager)->allows('refunds.issue'))->toBeFalse()
        ->and(Gate::forUser($manager)->allows('editions.create'))->toBeTrue();
});

it('only lets super-admins view Horizon', function () {
    $admin = User::factory()->withRole(Role::SuperAdmin)->create();
    $finance = User::factory()->withRole(Role::Finance)->create();

    expect(Gate::forUser($admin)->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser($finance)->allows('viewHorizon'))->toBeFalse();
});
