<?php

namespace App\Data;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Entry;
use Illuminate\Support\Collection;

/**
 * What is in a cart, without prices. Phase 10's PriceCalculator turns the
 * per-category counts into fees (by date, currency and coupon).
 */
final readonly class CartSummary
{
    /**
     * @param  list<int>  $entryIds
     * @param  list<array{categoryId: int, category: string, type: string, count: int}>  $categories
     */
    public function __construct(
        public ?int $cartId,
        public ?int $editionId,
        public array $entryIds,
        public array $categories,
    ) {
        //
    }

    public static function empty(): self
    {
        return new self(null, null, [], []);
    }

    /**
     * @param  Collection<int, CartItem>  $items
     */
    public static function fromItems(Cart $cart, Collection $items): self
    {
        /** @var Collection<int, Entry> $entries */
        $entries = $items->map(fn (CartItem $item) => $item->entry)->filter()->values();

        $categories = $entries
            ->groupBy('category_id')
            ->map(fn (Collection $group) => [
                'categoryId' => (int) $group->first()->category_id,
                'category' => (string) $group->first()->category->name,
                'type' => $group->first()->type->value,
                'count' => $group->count(),
            ])
            ->sortBy('category')
            ->values()
            ->all();

        return new self(
            cartId: $cart->id,
            editionId: $cart->edition_id,
            entryIds: $entries->pluck('id')->map(fn ($id) => (int) $id)->all(),
            categories: $categories,
        );
    }

    public function totalEntries(): int
    {
        return count($this->entryIds);
    }

    public function isEmpty(): bool
    {
        return $this->entryIds === [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'totalEntries' => $this->totalEntries(),
            'categories' => $this->categories,
        ];
    }
}
