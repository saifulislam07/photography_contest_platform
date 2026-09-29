<?php

namespace Database\Factories;

use App\Models\Sponsor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sponsor>
 */
class SponsorFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'website' => 'https://'.fake()->unique()->domainName(),
            'description' => ['en' => '<p>'.fake()->sentence().'</p>'],
            'contact_name' => fake()->name(),
            'contact_email' => fake()->unique()->safeEmail(),
        ];
    }
}
