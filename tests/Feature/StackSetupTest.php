<?php

use App\Enums\Role;
use App\Jobs\QueueHealthCheck;
use App\Models\User;
use App\Settings\GeneralSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

it('renders the Vue home page through Inertia', function () {
    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Public/Home')
            ->where('app.name', app(GeneralSettings::class)->site_name)
        );
});

it('renders the admin dashboard from the admin:: namespace', function () {
    $admin = User::factory()->withRole(Role::SuperAdmin)->withTwoFactor()->create();

    $this->actingAs($admin)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertViewIs('admin::dashboard.index')
        ->assertSee('Dashboard');
});

it('dispatches the queue probe to the requested queue', function () {
    Queue::fake();

    QueueHealthCheck::dispatch('abc')->onQueue('media');

    Queue::assertPushedOn('media', QueueHealthCheck::class);
});

it('records when the queue probe is processed', function () {
    (new QueueHealthCheck('xyz'))->handle();

    expect(Cache::get(QueueHealthCheck::cacheKey('xyz')))->not->toBeNull();
});

it('enables strict Eloquent mode outside production', function () {
    expect(Model::preventsLazyLoading())->toBeTrue()
        ->and(Model::preventsSilentlyDiscardingAttributes())->toBeTrue()
        ->and(Model::preventsAccessingMissingAttributes())->toBeTrue();
});
