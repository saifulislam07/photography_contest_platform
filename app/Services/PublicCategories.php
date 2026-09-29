<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Prize;
use Illuminate\Database\Eloquent\Collection;

/**
 * Read side for the public site (Phase 6): the current edition's active
 * categories with their prizes, and the overall prizes.
 */
class PublicCategories
{
    public function __construct(private readonly CurrentEdition $currentEdition)
    {
        //
    }

    /**
     * Active categories of the current edition in display order, prizes eager-loaded by rank.
     *
     * @return Collection<int, Category>
     */
    public function categories(): Collection
    {
        $editionId = $this->currentEdition->get()?->id;

        if ($editionId === null) {
            return new Collection;
        }

        return Category::query()
            ->where('edition_id', $editionId)
            ->active()
            ->ordered()
            ->with(['prizes.sponsor.media', 'media'])
            ->get();
    }

    /**
     * One active category of the current edition by slug.
     */
    public function findBySlug(string $slug): ?Category
    {
        return $this->categories()->firstWhere('slug', $slug);
    }

    /**
     * Overall (not category-specific) prizes of the current edition, by rank.
     *
     * @return Collection<int, Prize>
     */
    public function overallPrizes(): Collection
    {
        $editionId = $this->currentEdition->get()?->id;

        if ($editionId === null) {
            return new Collection;
        }

        return Prize::query()
            ->where('edition_id', $editionId)
            ->whereNull('category_id')
            ->with('sponsor.media')
            ->orderBy('rank')
            ->orderBy('sort_order')
            ->get();
    }
}
