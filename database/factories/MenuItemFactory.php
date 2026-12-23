<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\MenuItem>
 */
class MenuItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'description' => fake()->sentence(8),
            'category' => '定食',
            'price' => fake()->numberBetween(300, 1200),
            'is_active' => true,
            'sort_order' => 0,
            'photo_path' => null,
            'daily_limit' => null,
        ];
    }
}
