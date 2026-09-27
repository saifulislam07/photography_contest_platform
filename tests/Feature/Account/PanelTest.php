<?php

use App\Actions\Editions\ActivateEdition;
use App\Actions\Editions\SaveEditionPhaseWindows;
use App\Models\Edition;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('sends guests to login', function (string $url) {
    $this->get($url)->assertRedirect(route('login'));
})->with(['/account', '/account/profile', '/account/settings', '/account/entries']);

it('shows the dashboard with edition, deadlines and zero counts', function () {
    $this->travelTo('2026-03-15 00:00:00');
    $edition = Edition::factory()->create(['name' => 'Photo Awards 2026', 'timezone' => 'UTC']);
    app(SaveEditionPhaseWindows::class)->handle($edition, [
        'announced' => '2026-02-01 00:00',
        'early_bird' => '2026-03-01 00:00',
        'regular' => '2026-04-01 00:00',
        'closed' => '2026-05-01 00:00',
    ]);
    app(ActivateEdition::class)->handle($edition);

    $this->actingAs(User::factory()->create())
        ->get(route('account.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('User/Dashboard')
            ->where('edition.phase', 'early_bird')
            ->where('countdown.target', '2026-04-01T00:00:00Z')
            ->where('entryCounts', ['draft' => 0, 'unpaid' => 0, 'submitted' => 0])
            ->where('emailVerified', true)
            // current + future phases only
            ->has('deadlines', 3)
            ->where('deadlines.0.phase', 'early_bird')
            ->where('deadlines.0.current', true));
});

it('shows a verify-email reminder to unverified users', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('account.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('emailVerified', false));
});

it('shows coming-soon pages for sections built later', function (string $section) {
    $this->actingAs(User::factory()->create())
        ->get(route('account.section', $section))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('User/ComingSoon')->where('section', $section));
})->with(['entries', 'cart', 'payments', 'results', 'certificates']);

it('marks panel pages noindex', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->actingAs(User::factory()->create())
        ->get(route('account.dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('seo.robots', 'noindex, nofollow'));
});
