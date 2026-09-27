<?php

namespace Database\Factories;

use App\Enums\EntryStatus;
use App\Models\Category;
use App\Models\Entry;
use App\Models\User;
use App\Services\Entries\EntryCodeGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Entry>
 */
class EntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(3),
            'ai_declaration' => 'none',
            'editing_declaration_accepted' => true,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Entry $entry) {
            $category = $entry->category_id ? Category::query()->findOrFail($entry->category_id) : Category::factory()->create();

            $entry->forceFill([
                'category_id' => $category->id,
                'edition_id' => $category->edition_id,
                'type' => $category->type,
                'user_id' => $entry->user_id ?? User::factory()->create()->id,
                'code' => $entry->code ?? app(EntryCodeGenerator::class)->generate($category->edition()->firstOrFail()),
            ]);
        });
    }

    public function status(EntryStatus $status): static
    {
        return $this->afterMaking(fn (Entry $entry) => $entry->status = $status);
    }
}
