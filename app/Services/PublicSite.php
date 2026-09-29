<?php

namespace App\Services;

use App\Enums\EditionPhase;
use App\Models\Category;
use App\Models\Faq;
use App\Models\JuryMember;
use App\Models\Page;
use App\Models\Prize;
use App\Settings\BrandingSettings;
use Carbon\CarbonImmutable;

/**
 * Read models for the public site, shaped for Inertia (plain arrays).
 */
class PublicSite
{
    public function __construct(
        private readonly CurrentEdition $currentEdition,
        private readonly PublicCategories $categories,
    ) {
        //
    }

    public function phase(): EditionPhase
    {
        return $this->currentEdition->get()->phase ?? EditionPhase::Draft;
    }

    /** @var list<array<string, mixed>>|null */
    private ?array $categoriesMemo = null;

    /** @var list<array{phase: string, label: string, startsAt: string, endsAt: string|null, current: bool, acceptsSubmissions: bool}>|null */
    private ?array $timelineMemo = null;

    /**
     * @return list<array<string, mixed>>
     */
    public function categories(): array
    {
        return $this->categoriesMemo ??= $this->categories->categories()
            ->map(fn (Category $category) => $this->categorySummary($category))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function categorySummary(Category $category): array
    {
        $cover = $category->getFirstMedia(Category::COVER);
        $rules = $category->uploadRules();

        return [
            'slug' => $category->slug,
            'name' => $category->name,
            'type' => $category->type->value,
            'typeLabel' => __($category->type->label()),
            'description' => $category->description,
            'isYouth' => $category->is_youth,
            'isMonochrome' => $category->color_mode->value === 'monochrome',
            'minImages' => $rules->minImages(),
            'maxImages' => $rules->maxImages(),
            'cover' => $cover ? ['src' => $cover->getUrl('card'), 'large' => $cover->getUrl('hero')] : null,
            'prizes' => $category->prizes->map(fn (Prize $prize) => $this->prize($prize))->values()->all(),
        ];
    }

    /**
     * The home hero photo: the one set under Branding, else the first category cover.
     */
    public function heroImage(): ?string
    {
        return app(BrandingSettings::class)->heroImageUrl()
            ?? collect($this->categories())->first(fn ($category) => $category['cover'] !== null)['cover']['large'] ?? null;
    }

    /**
     * Key figures for the hero strip (entries in the current edition only).
     *
     * @return list<array{value: string, label: string}>
     */
    public function highlights(): array
    {
        $edition = $this->currentEdition->get();

        if ($edition === null) {
            return [];
        }

        $prizeFund = (int) Prize::query()->where('edition_id', $edition->id)->where('currency', $edition->currency)->sum('cash_amount');
        $juryCount = JuryMember::query()->where('edition_id', $edition->id)->published()->count();

        return array_values(array_filter([
            ['value' => (string) count($this->categories()), 'label' => __('Categories')],
            $prizeFund > 0 ? ['value' => $edition->currency.' '.number_format($prizeFund / 100), 'label' => __('In prizes')] : null,
            $juryCount > 0 ? ['value' => (string) $juryCount, 'label' => __('Jury members')] : null,
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    public function prize(Prize $prize): array
    {
        return [
            'title' => $prize->title,
            'rank' => $prize->rank,
            'cash' => $prize->formattedCash(),
            'description' => $prize->description,
            // Sponsor awards (Phase 19): the sponsor's logo next to the prize.
            'sponsor' => $prize->sponsor ? [
                'name' => $prize->sponsor->name,
                'logo' => $prize->sponsor->logoUrl(),
                'url' => route('sponsors.go', [$prize->sponsor, 'prizes_page']),
            ] : null,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function overallPrizes(): array
    {
        return $this->categories->overallPrizes()->map(fn (Prize $prize) => $this->prize($prize))->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function jury(?int $limit = null): array
    {
        $editionId = $this->currentEdition->get()?->id;

        if ($editionId === null) {
            return [];
        }

        return JuryMember::query()
            ->where('edition_id', $editionId)
            ->published()
            ->ordered()
            ->with('media')
            ->when($limit, fn ($query) => $query->limit($limit))
            ->get()
            ->map(fn (JuryMember $member) => $member->toPublicArray())
            ->values()
            ->all();
    }

    /**
     * Published FAQs, grouped by their heading.
     *
     * @return list<array{group: string, items: list<array{id: int, question: string, answer: string}>}>
     */
    public function faqGroups(?int $limit = null): array
    {
        return Faq::query()->published()->ordered()
            ->when($limit, fn ($query) => $query->limit($limit))
            ->get()
            ->groupBy(fn (Faq $faq) => $faq->group ?: __('General'))
            ->map(fn ($items, $group) => [
                'group' => (string) $group,
                'items' => $items->map(fn (Faq $faq) => ['id' => $faq->id, 'question' => $faq->question, 'answer' => $faq->answer])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * The edition timeline: each scheduled phase with its start and end (next start).
     *
     * @return list<array{phase: string, label: string, startsAt: string, endsAt: string|null, current: bool, acceptsSubmissions: bool}>
     */
    public function timeline(): array
    {
        if ($this->timelineMemo !== null) {
            return $this->timelineMemo;
        }

        $edition = $this->currentEdition->model();

        if ($edition === null) {
            return $this->timelineMemo = [];
        }

        $windows = $edition->phaseWindows->values();

        return $this->timelineMemo = $windows->map(fn ($window, $index) => [
            'phase' => $window->phase->value,
            'label' => __($window->phase->label()),
            'startsAt' => $window->starts_at->toIso8601ZuluString(),
            'endsAt' => $windows->get($index + 1)?->starts_at->toIso8601ZuluString(),
            'current' => $window->phase === $edition->current_phase,
            'acceptsSubmissions' => $window->phase->acceptsSubmissions(),
        ])->all();
    }

    /**
     * What the home countdown counts down to in the current phase, if anything.
     *
     * @return array{target: string, label: string}|null
     */
    public function countdown(): ?array
    {
        $edition = $this->currentEdition->get();

        if ($edition === null) {
            return null;
        }

        $now = CarbonImmutable::now();
        $timeline = collect($this->timeline());

        if ($edition->phase === EditionPhase::Announced) {
            $opening = $timeline->first(fn ($item) => $item['acceptsSubmissions'] && CarbonImmutable::parse($item['startsAt'])->isAfter($now));

            return $opening ? ['target' => $opening['startsAt'], 'label' => __('Entries open in')] : null;
        }

        if ($edition->phase->acceptsSubmissions() && $edition->nextPhaseAt !== null) {
            $label = match (true) {
                $edition->nextPhase?->acceptsSubmissions() && $edition->phase === EditionPhase::EarlyBird => __('Early-bird prices end in'),
                $edition->nextPhase?->acceptsSubmissions() => __('Prices rise in'),
                default => __('Entries close in'),
            };

            return ['target' => $edition->nextPhaseAt->toIso8601ZuluString(), 'label' => $label];
        }

        return null;
    }

    /**
     * Intro text from a CMS page (first part of its body), when it exists and is published.
     */
    public function pageIntro(string $slug): ?string
    {
        return Page::query()->published()->where('slug', $slug)->first()?->body;
    }
}
