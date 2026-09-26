<?php

namespace Database\Factories;

use App\Enums\EditionPhase;
use App\Models\Edition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Edition>
 */
class EditionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $year = fake()->unique()->numberBetween(2030, 2099);

        return [
            'name' => "Photo Awards {$year}",
            'year' => $year,
            'timezone' => 'Asia/Dhaka',
            'default_currency' => 'USD',
            'settings' => [],
        ];
    }

    public function active(): static
    {
        return $this->afterCreating(fn (Edition $edition) => $edition->forceFill(['is_active' => true])->save());
    }

    /**
     * Phase windows given as UTC start strings keyed by phase.
     *
     * @param  array<string, string>  $starts
     */
    public function withWindows(array $starts): static
    {
        return $this->afterCreating(function (Edition $edition) use ($starts) {
            foreach ($starts as $phase => $startsAt) {
                $edition->phaseWindows()->create(['phase' => EditionPhase::from($phase), 'starts_at' => $startsAt]);
            }
        });
    }
}
