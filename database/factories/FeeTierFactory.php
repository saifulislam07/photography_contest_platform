<?php

namespace Database\Factories;

use App\Enums\EditionPhase;
use App\Enums\PricingModel;
use App\Models\Edition;
use App\Models\FeeTier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FeeTier>
 */
class FeeTierFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'edition_id' => Edition::factory(),
            'phase' => EditionPhase::Regular,
            'category_id' => null,
            'pricing_model' => PricingModel::PerEntry,
            'prices' => ['USD' => ['first_entry' => 2500], 'BDT' => ['first_entry' => 150000]],
        ];
    }

    /**
     * @param  array<string, array<string, int>>  $prices
     */
    public function model(PricingModel $model, array $prices): static
    {
        return $this->state(fn () => ['pricing_model' => $model, 'prices' => $prices]);
    }

    public function phase(EditionPhase $phase): static
    {
        return $this->state(fn () => ['phase' => $phase]);
    }
}
