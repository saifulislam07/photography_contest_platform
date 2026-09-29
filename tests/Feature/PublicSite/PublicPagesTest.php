<?php

use App\Actions\Editions\ActivateEdition;
use App\Actions\Editions\SaveEditionPhaseWindows;
use App\Models\Category;
use App\Models\Edition;
use App\Models\Faq;
use App\Models\JuryMember;
use App\Models\Page;
use App\Models\Prize;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->travelTo('2026-03-15 00:00:00');
    $this->edition = Edition::factory()->create(['name' => 'Photo Awards 2026', 'timezone' => 'Asia/Dhaka']);
    app(SaveEditionPhaseWindows::class)->handle($this->edition, [
        'early_bird' => '2026-03-01 00:00',
        'regular' => '2026-04-01 00:00',
        'judging' => '2026-06-01 00:00',
        'results' => '2026-08-01 00:00',
    ]);
    app(ActivateEdition::class)->handle($this->edition);
});

it('renders every public page with its own SEO title', function (string $route, string $component, string $title) {
    $this->get(route($route))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component($component)
            ->where('seo.title', "{$title} — International Photography Awards")
            ->has('seo.description'))
        ->assertSee('<title data-inertia="">'.e($title).' — International Photography Awards</title>', false);
})->with([
    ['categories.index', 'Public/Categories/Index', 'Categories'],
    ['prizes', 'Public/Prizes', 'Prizes'],
    ['jury', 'Public/Jury', 'Jury'],
    ['fees', 'Public/Fees', 'Fees & Deadlines'],
    ['faq', 'Public/Faq', 'FAQ'],
    ['contact', 'Public/Contact', 'Contact'],
    ['blog.index', 'Public/Blog/Index', 'News'],
]);

it('shows a category with its rules, prizes and upload requirements', function () {
    $category = Category::factory()->for($this->edition)->series(3, 6)->create([
        'name' => ['en' => 'Photo Story'],
        'description' => ['en' => '<p>Tell a story.</p>'],
        'rules' => ['en' => '<p>No composites.</p>'],
        'min_long_edge_px' => 2400,
        'max_file_mb' => 30,
    ]);
    Prize::factory()->for($this->edition)->create(['category_id' => $category->id, 'title' => ['en' => 'Best Story'], 'cash_amount' => 150000]);

    $this->get(route('categories.show', $category->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Public/Categories/Show')
            ->where('category.name', 'Photo Story')
            ->where('category.rules', '<p>No composites.</p>')
            ->where('category.minImages', 3)
            ->where('category.maxImages', 6)
            ->where('category.upload.minLongEdgePx', 2400)
            ->where('category.upload.maxFileBytes', 30 * 1024 * 1024)
            ->where('category.prizes.0.title', 'Best Story')
            ->where('category.prizes.0.cash', 'USD 1,500')
            ->where('seo.title', 'Photo Story — International Photography Awards')
            ->where('seo.description', 'Tell a story.'));
});

it('404s for hidden categories and categories of other editions', function () {
    $hidden = Category::factory()->for($this->edition)->inactive()->create();
    $foreign = Category::factory()->create();

    $this->get(route('categories.show', $hidden->slug))->assertNotFound();
    $this->get(route('categories.show', $foreign->slug))->assertNotFound();
});

it('renders branded pages for common HTTP errors', function (int $status, string $title) {
    Route::get("/_test/errors/{$status}", fn () => abort($status));

    $this->get("/_test/errors/{$status}")
        ->assertStatus($status)
        ->assertSee($title)
        ->assertSee('Return to')
        ->assertSee('HTTP')
        ->assertSee((string) $status);
})->with([
    'forbidden' => [403, 'This area is reserved'],
    'not found' => [404, 'This frame is missing'],
    'session expired' => [419, 'Your session has expired'],
    'rate limited' => [429, 'A brief pause between shots'],
    'server error' => [500, 'The darkroom needs a moment'],
    'unavailable' => [503, 'The gallery is taking a pause'],
]);

it('lists only published jury members of the current edition', function () {
    JuryMember::factory()->for($this->edition)->create(['name' => 'Visible Judge', 'country' => 'BD']);
    JuryMember::factory()->for($this->edition)->unpublished()->create(['name' => 'Hidden Judge']);
    JuryMember::factory()->create(['name' => 'Other Edition Judge']);

    $this->get(route('jury'))->assertInertia(fn (Assert $page) => $page
        ->has('jury', 1)
        ->where('jury.0.name', 'Visible Judge')
        ->where('jury.0.country', 'Bangladesh'));
});

it('builds the fees & deadlines timeline with start and end times', function () {
    Page::factory()->create(['slug' => 'fees-and-deadlines', 'body' => ['en' => '<p>Intro text</p>']]);

    $this->get(route('fees'))->assertInertia(fn (Assert $page) => $page
        ->where('intro', '<p>Intro text</p>')
        ->where('fees', null)
        ->has('timeline', 4)
        ->where('timeline.0.phase', 'early_bird')
        ->where('timeline.0.startsAt', '2026-02-28T18:00:00Z')
        ->where('timeline.0.endsAt', '2026-03-31T18:00:00Z')
        ->where('timeline.0.current', true)
        ->where('timeline.3.endsAt', null));
});

it('groups FAQs by their heading', function () {
    Faq::factory()->create(['group' => ['en' => 'Payments'], 'question' => ['en' => 'Which cards?'], 'sort_order' => 2]);
    Faq::factory()->create(['group' => ['en' => 'Entering'], 'question' => ['en' => 'How many images?'], 'sort_order' => 1]);
    Faq::factory()->create(['group' => ['en' => 'Payments'], 'question' => ['en' => 'Refunds?'], 'sort_order' => 3, 'is_published' => false]);

    $this->get(route('faq'))->assertInertia(fn (Assert $page) => $page
        ->has('faqGroups', 2)
        ->where('faqGroups.0.group', 'Entering')
        ->where('faqGroups.1.group', 'Payments')
        ->has('faqGroups.1.items', 1));
});

it('shows an empty sponsors page and no sponsor strips while there are no sponsors', function () {
    $this->get('/sponsors')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Public/Sponsors')->where('tiers', []));

    $this->get('/')->assertInertia(fn (Assert $page) => $page->where('sponsors', []));
});

it('lets the contact and fees routes own their CMS pages', function () {
    Page::factory()->create(['slug' => 'contact', 'body' => ['en' => '<p>Write to us</p>']]);

    $this->get('/contact')->assertInertia(fn (Assert $page) => $page
        ->component('Public/Contact')
        ->where('intro', '<p>Write to us</p>'));
});

it('lists categories and public pages in the sitemap', function () {
    $category = Category::factory()->for($this->edition)->create(['name' => ['en' => 'Nature']]);
    Page::factory()->create(['slug' => 'fees-and-deadlines']);
    $path = storage_path('framework/testing/sitemap-public.xml');
    File::ensureDirectoryExists(dirname($path));

    try {
        $this->artisan('sitemap:generate', ['--path' => $path])->assertSuccessful();
        $xml = File::get($path);

        expect($xml)->toContain('<loc>'.route('categories.show', $category->slug).'</loc>')
            ->toContain('<loc>'.route('categories.index').'</loc>')
            ->toContain('<loc>'.route('prizes').'</loc>')
            ->toContain('<loc>'.route('fees').'</loc>')
            ->toContain('<loc>'.route('contact').'</loc>')
            ->and(substr_count($xml, '/fees-and-deadlines</loc>'))->toBe(1);
    } finally {
        File::delete($path);
    }
});
