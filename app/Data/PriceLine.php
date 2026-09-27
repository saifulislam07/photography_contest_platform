<?php

namespace App\Data;

use App\Enums\PricingModel;

/**
 * The fee for all cart entries of one category.
 */
final readonly class PriceLine
{
    /**
     * @param  list<int>  $unitPrices  price of each entry in minor units (sums to $amount); used by free-entry coupons
     */
    public function __construct(
        public int $categoryId,
        public string $category,
        public int $count,
        public PricingModel $model,
        public Money $amount,
        public array $unitPrices,
        public string $description,
        public ?int $tierId,
    ) {
        //
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'categoryId' => $this->categoryId,
            'category' => $this->category,
            'count' => $this->count,
            'model' => $this->model->value,
            'amount' => $this->amount->toArray(),
            'description' => $this->description,
        ];
    }
}
