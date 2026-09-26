<?php

namespace Database\Factories;

use App\Enums\CategoryType;
use App\Enums\ColorMode;
use App\Models\Category;
use App\Models\Edition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'edition_id' => Edition::factory(),
            'name' => ['en' => ucfirst(fake()->unique()->words(2, true))],
            'type' => CategoryType::Single,
            'description' => ['en' => '<p>'.fake()->sentence().'</p>'],
            'rules' => ['en' => '<p>'.fake()->sentence().'</p>'],
            'max_entries_per_user' => 10,
            'allowed_mimes' => ['image/jpeg'],
            'min_long_edge_px' => 1920,
            'max_long_edge_px' => null,
            'max_file_mb' => 50,
            'color_mode' => ColorMode::Any,
            'allows_ai_assisted' => false,
            'is_youth' => false,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }

    public function series(int $min = 3, int $max = 6): static
    {
        return $this->state(fn () => [
            'type' => CategoryType::Series,
            'series_min_images' => $min,
            'series_max_images' => $max,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
