<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Services\CurrentEdition;
use App\Services\HomeSections;
use App\Services\Pricing\FeeTable;
use App\Services\PublicCategories;
use App\Services\PublicSite;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The public, phase-aware website pages.
 */
class PublicPagesController extends Controller
{
    public function __construct(private readonly PublicSite $site)
    {
        //
    }

    public function home(HomeSections $homeSections): Response
    {
        $home = $homeSections->build();

        return Inertia::render('Public/Home', [
            'sections' => $home['sections'],
            ...$home['data'],
        ]);
    }

    public function categories(): Response
    {
        seo()->title(__('Categories'))->description(__('All categories of the contest, with their rules and prizes.'));

        return Inertia::render('Public/Categories/Index', [
            'categories' => $this->site->categories(),
        ]);
    }

    public function category(string $slug, PublicCategories $categories): Response
    {
        $category = $categories->findBySlug($slug);

        abort_if($category === null, 404);

        $cover = $category->getFirstMedia($category::COVER);

        seo()->title($category->name)
            ->description($category->description)
            ->image($cover?->getUrl('hero'));

        return Inertia::render('Public/Categories/Show', [
            'category' => [
                ...$this->site->categorySummary($category),
                'rules' => $category->rules,
                'upload' => $category->uploadRules()->toArray(),
                'allowedTypes' => $category->uploadRules()->allowedExtensions(),
                'allowsAiAssisted' => $category->allows_ai_assisted,
                'maxEntriesPerUser' => $category->max_entries_per_user,
            ],
        ]);
    }

    public function prizes(): Response
    {
        seo()->title(__('Prizes'))->description(__('Prizes and awards of the contest.'));

        return Inertia::render('Public/Prizes', [
            'overallPrizes' => $this->site->overallPrizes(),
            'categories' => array_values(array_filter($this->site->categories(), fn ($category) => $category['prizes'] !== [])),
        ]);
    }

    public function jury(): Response
    {
        seo()->title(__('Jury'))->description(__('Meet the jury of the contest.'));

        return Inertia::render('Public/Jury', ['jury' => $this->site->jury()]);
    }

    public function fees(FeeTable $fees, CurrentEdition $current): Response
    {
        seo()->title(__('Fees & Deadlines'))->description(__('Entry fees and all deadlines of the contest.'));

        return Inertia::render('Public/Fees', [
            'intro' => $this->site->pageIntro('fees-and-deadlines'),
            'timeline' => $this->site->timeline(),
            'fees' => ($edition = $current->model()) ? $fees->for($edition) : null,
        ]);
    }

    public function faq(): Response
    {
        seo()->title(__('FAQ'))->description(__('Answers to common questions about entering the contest.'));

        return Inertia::render('Public/Faq', ['faqGroups' => $this->site->faqGroups()]);
    }

    // SPONSORS SLOT: Phase 19 adds sponsors() and the /sponsors route. Until then there is
    // no page, and <SponsorStrip> renders nothing because the shared `sponsors` prop is empty.
}
