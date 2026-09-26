<?php

namespace Database\Factories;

use App\Models\Faq;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Faq>
 */
class FaqFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'question' => ['en' => rtrim(fake()->sentence(), '.').'?'],
            'answer' => ['en' => '<p>'.fake()->paragraph().'</p>'],
            'group' => ['en' => 'General'],
            'sort_order' => 0,
            'is_published' => true,
        ];
    }
}
