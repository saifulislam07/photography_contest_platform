<?php

namespace Database\Factories;

use App\Models\Edition;
use App\Models\JuryMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JuryMember>
 */
class JuryMemberFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'edition_id' => Edition::factory(),
            'name' => fake()->name(),
            'country' => fake()->randomElement(['BD', 'US', 'GB', 'IN', 'FR']),
            'title' => ['en' => 'Photographer'],
            'bio' => ['en' => '<p>'.fake()->sentence().'</p>'],
            'website' => null,
            'sort_order' => 0,
            'is_published' => true,
        ];
    }

    public function unpublished(): static
    {
        return $this->state(fn () => ['is_published' => false]);
    }
}
