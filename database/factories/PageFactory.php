<?php

namespace Database\Factories;

use App\Enums\PageTemplate;
use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Page>
 */
class PageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => ['en' => ucfirst(fake()->unique()->words(3, true))],
            'body' => ['en' => '<p>'.fake()->paragraph().'</p>'],
            'template' => PageTemplate::Default,
            'is_published' => true,
            'show_in_footer' => false,
            'sort_order' => 0,
        ];
    }

    public function draft(): static
    {
        return $this->state(fn () => ['is_published' => false]);
    }
}
