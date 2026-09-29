<?php

use App\Actions\Editions\ActivateEdition;
use App\Actions\Editions\CloneEdition;
use App\Enums\Role;
use App\Enums\SponsorPlacement;
use App\Mail\TemplateMail;
use App\Models\Edition;
use App\Models\EditionSponsor;
use App\Models\Prize;
use App\Models\Sponsor;
use App\Models\SponsorStat;
use App\Models\SponsorTier;
use App\Models\User;
use App\Services\Sponsors\SponsorCounter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('public');
    Mail::fake();

    $this->edition = Edition::factory()->create(['year' => 2029, 'name' => 'Photo Awards 2029']);
    app(ActivateEdition::class)->handle($this->edition);

    $this->gold = new SponsorTier(['name' => 'Gold', 'rank' => 1, 'benefits' => ['en' => 'Logo on every page']]);
    $this->gold->edition_id = $this->edition->id;
    $this->gold->save();

    $this->lumen = Sponsor::factory()->create(['name' => 'Lumen Optics', 'website' => 'https://lumen.example']);
    $this->lumen->addMedia(UploadedFile::fake()->image('lumen.png', 300, 100))->toMediaCollection(Sponsor::LOGO);
    $this->papyrus = Sponsor::factory()->create(['name' => 'Papyrus Print', 'website' => 'https://papyrus.example/?ref=x']);
    $this->hidden = Sponsor::factory()->create(['name' => 'Secret Deal']);
    $this->other = Sponsor::factory()->create(['name' => 'Other Year Co']);

    $assign = fn (Sponsor $s, array $placements, bool $visible = true, ?Edition $edition = null) => EditionSponsor::query()->create([
        'edition_id' => ($edition ?? $this->edition)->id, 'sponsor_id' => $s->id, 'tier_id' => $edition ? null : $this->gold->id,
        'placements' => $placements, 'is_visible' => $visible, 'sort_order' => 0,
    ]);
    $assign($this->lumen, ['home_strip', 'footer', 'emails']);
    $assign($this->papyrus, ['category_page']);
    $assign($this->hidden, ['home_strip'], false);
    $assign($this->other, ['home_strip'], true, Edition::factory()->create(['year' => 2028]));
});

function statFor(Sponsor $sponsor, string $placement): ?SponsorStat
{
    return SponsorStat::query()->where('sponsor_id', $sponsor->id)->where('placement', $placement)->first();
}

describe('placements', function () {
    it('shares only visible sponsors of the active edition, with their placements', function () {
        $this->get(route('home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('sponsors', 2)
            ->where('sponsors.0.slug', 'lumen-optics')
            ->where('sponsors.0.placements', ['home_strip', 'footer']) // emails are not a page placement
            ->where('sponsors.0.tier', 'Gold')
            ->where('sponsors.1.slug', 'papyrus-print')
            ->missing('sponsors.0.website'));

        $props = json_encode($this->get(route('home'))->viewData('page')['props']);
        expect($props)->not->toContain('Secret Deal')->not->toContain('Other Year Co')->not->toContain('contact_email');
    });

    it('lists sponsors by tier on the sponsors page', function () {
        $this->get(route('sponsors'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Sponsors')
            ->has('tiers', 1)
            ->where('tiers.0.name', 'Gold')
            ->where('tiers.0.benefits', 'Logo on every page')
            ->has('tiers.0.sponsors', 2));
    });

    it('updates the shared list when staff change a placement', function () {
        $this->get(route('home'));
        EditionSponsor::query()->where('sponsor_id', $this->papyrus->id)->sole()->update(['is_visible' => false]);

        $this->get(route('home'))->assertInertia(fn (Assert $page) => $page->has('sponsors', 1));
    });

    it('shows sponsor logos in emails only for the emails placement, and counts them', function () {
        $html = (new TemplateMail('edition.announced', ['edition_name' => 'x', 'opens_at' => 'y', 'deadline' => 'z', 'edition_url' => 'https://e.test']))->render();

        expect($html)->toContain('Lumen Optics')->toContain(route('sponsors.go', ['lumen-optics', 'emails']))->not->toContain('Papyrus');
        expect(statFor($this->lumen, 'emails')->impressions)->toBe(1);
    });

    it('shows the sponsor on sponsor awards', function () {
        Prize::factory()->for($this->edition)->create(['title' => ['en' => 'Lumen Award'], 'sponsor_id' => $this->lumen->id]);

        $this->get(route('prizes'))->assertInertia(fn (Assert $page) => $page
            ->where('overallPrizes.0.sponsor.name', 'Lumen Optics')
            ->where('overallPrizes.0.sponsor.url', route('sponsors.go', ['lumen-optics', 'prizes_page'])));

        $this->lumen->delete();
        expect(Prize::query()->sole()->sponsor_id)->toBeNull();
    });
});

describe('tracking', function () {
    it('redirects clicks to the sponsor with UTM tags and counts them', function () {
        $this->get(route('sponsors.go', ['lumen-optics', 'home_strip']))
            ->assertRedirect('https://lumen.example?utm_source=photo-contest&utm_medium=sponsorship&utm_campaign=home_strip');
        $this->get(route('sponsors.go', ['lumen-optics', 'home_strip']));
        $this->get(route('sponsors.go', ['papyrus-print', 'category_page']))
            ->assertRedirect('https://papyrus.example/?ref=x&utm_source=photo-contest&utm_medium=sponsorship&utm_campaign=category_page');

        expect(statFor($this->lumen, 'home_strip'))->clicks->toBe(2)->impressions->toBe(0)
            ->and(statFor($this->lumen, 'home_strip')->date->isToday())->toBeTrue()
            ->and(statFor($this->lumen, 'home_strip')->edition_id)->toBe($this->edition->id)
            ->and(statFor($this->papyrus, 'category_page')->clicks)->toBe(1);
    });

    it('does not count placements a sponsor is not shown in, hidden sponsors or unknown placements', function () {
        $this->get(route('sponsors.go', ['papyrus-print', 'home_strip']))->assertRedirect(); // still goes to the site
        $this->get(route('sponsors.go', ['secret-deal', 'home_strip']))->assertRedirect();
        $this->get(route('sponsors.go', ['lumen-optics', 'nowhere']))->assertNotFound();
        $this->get(route('sponsors.go', ['no-such-sponsor', 'home_strip']))->assertNotFound();

        expect(SponsorStat::query()->count())->toBe(0);
    });

    it('counts impressions from the strips without a CSRF token or personal data', function () {
        $this->postJson(route('sponsors.impressions'), ['placement' => 'home_strip', 'sponsors' => ['lumen-optics', 'secret-deal', 'papyrus-print', 'lumen-optics']])
            ->assertNoContent();
        $this->postJson(route('sponsors.impressions'), ['placement' => 'category_page', 'sponsors' => ['papyrus-print']])->assertNoContent();
        $this->postJson(route('sponsors.impressions'), ['placement' => 'sponsors_page', 'sponsors' => ['lumen-optics', 'papyrus-print']])->assertNoContent();
        $this->postJson(route('sponsors.impressions'), ['placement' => 'emails', 'sponsors' => ['lumen-optics']])->assertNoContent(); // only real sends count

        expect(statFor($this->lumen, 'home_strip')->impressions)->toBe(1)
            ->and(statFor($this->papyrus, 'home_strip'))->toBeNull()
            ->and(statFor($this->papyrus, 'category_page')->impressions)->toBe(1)
            ->and(statFor($this->papyrus, 'sponsors_page')->impressions)->toBe(1)
            ->and(statFor($this->lumen, 'emails'))->toBeNull()
            ->and(SponsorStat::query()->where('sponsor_id', $this->hidden->id)->exists())->toBeFalse();

        expect(array_keys(SponsorStat::query()->first()->getAttributes()))
            ->toEqualCanonicalizing(['id', 'sponsor_id', 'edition_id', 'date', 'placement', 'impressions', 'clicks', 'created_at', 'updated_at']);
    });

    it('gathers counts in Redis and flushes finished days to the database', function () {
        try {
            Redis::connection()->ping();
        } catch (Throwable) {
            $this->markTestSkipped('Redis is not reachable.');
        }

        config(['sponsors.counter' => 'redis', 'database.redis.options.prefix' => 'sponsor-test-'.uniqid().':']);
        app()->forgetInstance('redis');
        Redis::purge();

        $counter = app(SponsorCounter::class);
        $this->travelTo(now()->subDay());
        $counter->record($this->lumen->id, $this->edition->id, SponsorPlacement::HomeStrip, SponsorCounter::IMPRESSIONS, 5);
        $counter->record($this->lumen->id, $this->edition->id, SponsorPlacement::HomeStrip, SponsorCounter::CLICKS);
        $this->travelBack();
        $counter->record($this->lumen->id, $this->edition->id, SponsorPlacement::Footer, SponsorCounter::IMPRESSIONS, 3);

        expect(SponsorStat::query()->count())->toBe(0);

        $this->artisan('sponsors:flush-stats')->assertSuccessful();
        expect(statFor($this->lumen, 'home_strip'))->impressions->toBe(5)->clicks->toBe(1)
            ->and(statFor($this->lumen, 'footer'))->toBeNull(); // today is still open

        $this->artisan('sponsors:flush-stats', ['--today' => true])->assertSuccessful();
        $counter->record($this->lumen->id, $this->edition->id, SponsorPlacement::Footer, SponsorCounter::IMPRESSIONS, 2);
        $this->artisan('sponsors:flush-stats', ['--today' => true])->assertSuccessful();

        expect(statFor($this->lumen, 'footer')->impressions)->toBe(5)
            ->and(statFor($this->lumen, 'home_strip')->impressions)->toBe(5); // flushed once, not twice

        Redis::connection()->del('sponsor-stats:days');
    });
});

describe('sponsor viewers', function () {
    beforeEach(function () {
        SponsorStat::query()->create(['sponsor_id' => $this->lumen->id, 'edition_id' => $this->edition->id, 'date' => now()->subDays(2)->toDateString(), 'placement' => 'home_strip', 'impressions' => 1200, 'clicks' => 36]);
        SponsorStat::query()->create(['sponsor_id' => $this->papyrus->id, 'edition_id' => $this->edition->id, 'date' => now()->subDays(2)->toDateString(), 'placement' => 'category_page', 'impressions' => 987654, 'clicks' => 4321]);

        $this->manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();
        $this->actingAs($this->manager)->post(route('admin.sponsors.viewers.store', $this->lumen), ['name' => 'Nadia Karim', 'email' => 'nadia@lumen.example'])
            ->assertSessionHas('status');
        $this->viewer = User::query()->where('email', 'nadia@lumen.example')->sole();
    });

    it('invites the sponsor contact with a link to choose a password', function () {
        expect($this->viewer->sponsor_id)->toBe($this->lumen->id)->and($this->viewer->hasRole('sponsor-viewer'))->toBeTrue();
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail) => $mail->key === 'sponsor.invitation' && $mail->hasTo('nadia@lumen.example')
            && str_contains($mail->data['action_url'], '/reset-password/'));
    });

    it('shows a sponsor viewer only their own sponsor\'s data', function () {
        $this->actingAs($this->viewer)->get(route('sponsor.dashboard'))->assertOk()
            ->assertSee('Lumen Optics')->assertSee('1,200')->assertSee('36')
            ->assertDontSee('Papyrus')->assertDontSee('987,654');

        $pdf = $this->get(route('sponsor.report.pdf', ['edition' => $this->edition->id]))->assertOk();
        expect($pdf->headers->get('content-type'))->toBe('application/pdf')
            ->and($pdf->headers->get('content-disposition'))->toContain('lumen-optics-2029-report.pdf');

        // Another sponsor's report, the admin area and the photographer panel are closed.
        $this->get(route('admin.sponsors.report', $this->papyrus))->assertForbidden();
        $this->get(route('admin.dashboard'))->assertForbidden();
        $this->get(route('sponsor.report.pdf', ['edition' => Edition::factory()->create(['year' => 2031])->id]))->assertNotFound();
        $this->get(route('account.dashboard'))->assertRedirect(route('sponsor.dashboard'));
    });

    it('keeps everyone else out of the sponsor area', function () {
        $this->actingAs(User::factory()->create())->get(route('sponsor.dashboard'))->assertForbidden();
        $this->actingAs($this->manager)->get(route('sponsor.dashboard'))->assertForbidden();

        // A viewer whose access was removed.
        $this->delete(route('admin.sponsors.viewers.destroy', [$this->lumen, $this->viewer]))->assertSessionHas('status');
        $this->actingAs($this->viewer->fresh())->get(route('sponsor.dashboard'))->assertForbidden();
    });

    it('refuses staff and judges as sponsor viewers', function () {
        $this->post(route('admin.sponsors.viewers.store', $this->papyrus), ['name' => 'x', 'email' => $this->manager->email])->assertSessionHasErrors('email');
        $this->post(route('admin.sponsors.viewers.store', $this->papyrus), ['name' => 'x', 'email' => 'nadia@lumen.example'])->assertSessionHasErrors('email');
    });
});

describe('admin', function () {
    beforeEach(function () {
        $this->manager = User::factory()->withRole(Role::ContestManager)->withTwoFactor()->create();
        $this->actingAs($this->manager);
    });

    it('creates sponsors with logos and assigns them to an edition', function () {
        $this->post(route('admin.sponsors.store'), [
            'name' => 'Aperture House', 'website' => 'https://aperture.example', 'description' => ['en' => '<p>Cameras</p>'],
            'logo' => UploadedFile::fake()->image('a.png', 200, 80), 'logo_dark' => UploadedFile::fake()->image('b.png', 200, 80),
        ])->assertRedirect();
        $sponsor = Sponsor::query()->where('slug', 'aperture-house')->sole();
        expect($sponsor->logoUrl())->not->toBeNull()->and($sponsor->logoUrl(dark: true))->not->toBe($sponsor->logoUrl());

        $this->post(route('admin.editions.sponsors.store', $this->edition), ['sponsor_id' => $sponsor->id, 'tier_id' => $this->gold->id])->assertSessionHas('status');
        $assignment = EditionSponsor::query()->where('sponsor_id', $sponsor->id)->sole();

        $this->put(route('admin.editions.sponsors.update', [$this->edition, $assignment]), ['tier_id' => $this->gold->id, 'placements' => ['results_page', 'bogus'], 'is_visible' => 1])
            ->assertSessionHasErrors('placements.1');
        $this->put(route('admin.editions.sponsors.update', [$this->edition, $assignment]), ['tier_id' => $this->gold->id, 'placements' => ['results_page', 'emails'], 'is_visible' => 1, 'sort_order' => 3])
            ->assertSessionHas('status');
        expect($assignment->fresh()->placements)->toBe(['results_page', 'emails']);

        $this->get(route('admin.editions.sponsors.index', $this->edition))->assertOk()->assertSee('Aperture House')->assertSee('Gold');
        $this->get(route('admin.sponsors.index'))->assertOk()->assertSee('Aperture House');
        $this->get(route('admin.sponsors.edit', $sponsor))->assertOk();
        $this->get(route('admin.sponsors.report', $this->lumen))->assertOk()->assertSee('Exposure report');
        $this->get(route('admin.sponsors.report.pdf', [$this->lumen, $this->edition]))->assertOk();
    });

    it('manages tiers', function () {
        $this->post(route('admin.editions.sponsor-tiers.store', $this->edition), ['name' => 'Media partner', 'rank' => 3])->assertSessionHas('status');
        $tier = SponsorTier::query()->where('name', 'Media partner')->sole();
        $this->put(route('admin.editions.sponsor-tiers.update', [$this->edition, $tier]), ['name' => 'Media partners', 'rank' => 2, 'benefits' => ['en' => 'Logo in emails']])->assertSessionHas('status');
        $this->delete(route('admin.editions.sponsor-tiers.destroy', [$this->edition, $this->gold]))->assertSessionHas('status');

        expect($tier->fresh()->name)->toBe('Media partners')
            ->and(EditionSponsor::query()->where('sponsor_id', $this->lumen->id)->value('tier_id'))->toBeNull();
    });

    it('keeps sponsors away from staff without the permission', function () {
        $finance = User::factory()->withRole(Role::Finance)->withTwoFactor()->create();
        $this->actingAs($finance)->get(route('admin.sponsors.index'))->assertForbidden();
        $this->get(route('admin.editions.sponsors.index', $this->edition))->assertForbidden();
    });

    it('copies tiers and sponsors (hidden) when cloning an edition, if asked', function () {
        $plain = app(CloneEdition::class)->handle($this->edition);
        expect($plain->sponsorTiers()->count())->toBe(0)->and($plain->sponsorAssignments()->count())->toBe(0);

        $plain->forceDelete();
        $clone = app(CloneEdition::class)->handle($this->edition, withSponsors: true);

        expect($clone->sponsorTiers()->pluck('name')->all())->toBe(['Gold'])
            ->and($clone->sponsorAssignments()->count())->toBe(3)
            ->and($clone->sponsorAssignments()->where('is_visible', true)->count())->toBe(0)
            ->and($clone->sponsorAssignments()->where('sponsor_id', $this->lumen->id)->sole()->tier_id)->toBe($clone->sponsorTiers()->sole()->id);
    });
});
