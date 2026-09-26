<?php

namespace Database\Factories;

use App\Models\Edition;
use App\Models\Prize;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Prize>
 */
class PrizeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'edition_id' => Edition::factory(),
            'category_id' => null,
            'title' => ['en' => 'Winner'],
            'rank' => 1,
            'cash_amount' => 100_000,
            'currency' => 'USD',
            'description' => null,
            'sort_order' => 0,
        ];
    }
}
