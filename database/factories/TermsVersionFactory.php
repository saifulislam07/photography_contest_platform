<?php

namespace Database\Factories;

use App\Enums\TermsType;
use App\Models\TermsVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TermsVersion>
 */
class TermsVersionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => TermsType::Terms,
            'version' => fake()->unique()->numerify('#.#'),
            'body' => ['en' => '<p>'.fake()->paragraph().'</p>'],
            'requires_reacceptance' => false,
            'published_at' => now()->subDay(),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['published_at' => null]);
    }

    public function type(TermsType $type): static
    {
        return $this->state(fn () => ['type' => $type]);
    }

    public function requiringReacceptance(): static
    {
        return $this->state(fn () => ['requires_reacceptance' => true]);
    }
}
