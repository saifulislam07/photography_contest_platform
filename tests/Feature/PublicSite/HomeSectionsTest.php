<?php

use App\Actions\Editions\ActivateEdition;
use App\Actions\Editions\SaveEditionPhaseWindows;
use App\Enums\EditionPhase;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Faq;
use App\Models\JuryMember;
use App\Models\Prize;
use Inertia\Testing\AssertableInertia as Assert;

function activeEditionIn(EditionPhase $phase): Edition
{
    $edition = Edition::factory()->create();
    app(ActivateEdition::class)->handle($edition);
    $edition->forceFill(['current_phase' => $phase])->save();

    return $edition;
}

it('renders the configured sections for every phase', function (EditionPhase $phase, array $expected) {
    activeEditionIn($phase);

    $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('Public/Home')
        ->where('sections', $expected)
        ->where('edition.phase', $phase->value));
})->with([
    'draft' => [EditionPhase::Draft, ['hero', 'about', 'notify']],
    'announced' => [EditionPhase::Announced, ['hero', 'about', 'countdown', 'prizes', 'jury', 'notify']],
    'early bird' => [EditionPhase::EarlyBird, ['hero', 'countdown', 'categories', 'prizes', 'jury', 'fees', 'faq']],
    'regular' => [EditionPhase::Regular, ['hero', 'countdown', 'categories', 'prizes', 'jury', 'fees', 'faq']],
    'late' => [EditionPhase::Late, ['hero', 'countdown', 'categories', 'prizes', 'jury', 'fees', 'faq']],
    'closed' => [EditionPhase::Closed, ['judging', 'jury', 'timeline']],
    'judging' => [EditionPhase::Judging, ['judging', 'jury', 'timeline']],
    'results' => [EditionPhase::Results, ['winners', 'notify']],
    'archived' => [EditionPhase::Archived, ['winners', 'notify']],
]);

it('uses the draft sections when no edition is active', function () {
    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('sections', ['hero', 'about', 'notify'])
        ->where('edition', null));
});

it('takes the section list from config, not from code', function () {
    config(['home.sections.regular' => ['hero', 'faq']]);
    activeEditionIn(EditionPhase::Regular);

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('sections', ['hero', 'faq']));
});

it('loads only the data the sections need', function () {
    activeEditionIn(EditionPhase::Judging);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->has('jury')
        ->has('timeline')
        ->missing('categories')
        ->missing('faqGroups')
        ->missing('countdown'));
});

it('fills the entry-phase sections with the edition content', function () {
    $this->travelTo('2026-03-15 00:00:00');
    $edition = Edition::factory()->create(['timezone' => 'Asia/Dhaka']);
    app(SaveEditionPhaseWindows::class)->handle($edition, [
        'early_bird' => '2026-03-01 00:00',
        'regular' => '2026-04-01 00:00',
        'closed' => '2026-05-01 00:00',
    ]);
    app(ActivateEdition::class)->handle($edition);

    $category = Category::factory()->for($edition)->create(['name' => ['en' => 'Street']]);
    Prize::factory()->for($edition)->create(['category_id' => $category->id, 'title' => ['en' => 'Street Winner']]);
    Prize::factory()->for($edition)->create(['category_id' => null, 'title' => ['en' => 'Grand Prize']]);
    JuryMember::factory()->for($edition)->create(['name' => 'Ada Lens']);
    JuryMember::factory()->for($edition)->unpublished()->create(['name' => 'Hidden Judge']);
    Faq::factory()->create(['question' => ['en' => 'Can I enter twice?']]);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('edition.phase', 'early_bird')
        ->where('countdown.label', 'Early-bird prices end in')
        ->where('countdown.target', '2026-03-31T18:00:00Z')
        ->where('categories.0.name', 'Street')
        ->where('overallPrizes.0.title', 'Grand Prize')
        ->where('categoryPrizes.0.prize.title', 'Street Winner')
        ->has('jury', 1)
        ->where('jury.0.name', 'Ada Lens')
        ->where('faqGroups.0.items.0.question', 'Can I enter twice?')
        ->has('timeline', 3));
});

it('counts down to entries opening while announced', function () {
    $this->travelTo('2026-01-15 00:00:00');
    $edition = Edition::factory()->create(['timezone' => 'UTC']);
    app(SaveEditionPhaseWindows::class)->handle($edition, [
        'announced' => '2026-01-01 00:00',
        'early_bird' => '2026-02-01 00:00',
    ]);
    app(ActivateEdition::class)->handle($edition);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('edition.phase', 'announced')
        ->where('countdown.label', 'Entries open in')
        ->where('countdown.target', '2026-02-01T00:00:00Z'));
});

it('says entries close when the late phase ends', function () {
    $this->travelTo('2026-04-15 00:00:00');
    $edition = Edition::factory()->create(['timezone' => 'UTC']);
    app(SaveEditionPhaseWindows::class)->handle($edition, [
        'late' => '2026-04-01 00:00',
        'closed' => '2026-05-01 00:00',
    ]);
    app(ActivateEdition::class)->handle($edition);

    $this->get('/')->assertInertia(fn (Assert $page) => $page
        ->where('countdown.label', 'Entries close in')
        ->where('countdown.target', '2026-05-01T00:00:00Z'));
});
