<?php

namespace App\Services;

use App\Enums\EditionPhase;

/**
 * Picks the home page sections for the current phase (config/home.php) and
 * loads only the data those sections need.
 */
class HomeSections
{
    public function __construct(private readonly PublicSite $site)
    {
        //
    }

    /**
     * @return list<string>
     */
    public function keysFor(EditionPhase $phase): array
    {
        /** @var array<string, list<string>> $map */
        $map = config('home.sections');

        return $map[$phase->value] ?? $map['draft'];
    }

    /**
     * @return array{sections: list<string>, data: array<string, mixed>}
     */
    public function build(): array
    {
        $sections = $this->keysFor($this->site->phase());
        $data = [];

        foreach ($sections as $section) {
            $data += $this->dataFor($section);
        }

        return ['sections' => $sections, 'data' => $data];
    }

    /**
     * @return array<string, mixed>
     */
    private function dataFor(string $section): array
    {
        return match ($section) {
            'hero' => ['hero' => ['image' => $this->site->heroImage(), 'highlights' => $this->site->highlights()]],
            'about' => ['about' => $this->site->pageIntro('about')],
            'countdown' => ['countdown' => $this->site->countdown()],
            'categories' => ['categories' => $this->site->categories()],
            'prizes' => ['overallPrizes' => $this->site->overallPrizes(), 'categoryPrizes' => $this->categoryPrizeTeaser()],
            'jury' => ['jury' => $this->site->jury((int) config('home.limits.jury'))],
            'fees', 'timeline' => ['timeline' => $this->site->timeline()],
            'faq' => ['faqGroups' => $this->site->faqGroups((int) config('home.limits.faq'))],
            default => [], // notify, judging, winners use shared props only
        };
    }

    /**
     * The top prize of each category, for the prizes teaser.
     *
     * @return list<array{category: string, slug: string, prize: array<string, mixed>}>
     */
    private function categoryPrizeTeaser(): array
    {
        return collect($this->site->categories())
            ->filter(fn ($category) => $category['prizes'] !== [])
            ->map(fn ($category) => ['category' => $category['name'], 'slug' => $category['slug'], 'prize' => $category['prizes'][0]])
            ->values()
            ->all();
    }
}
