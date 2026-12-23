<?php

namespace Database\Factories;

use App\Models\MenuItem;
use App\Models\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\ReservationItem>
 */
class ReservationItemFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $price = fake()->numberBetween(300, 1200);

        return [
            'reservation_id' => Reservation::factory(),
            'menu_item_id' => MenuItem::factory(),
            'quantity' => fake()->numberBetween(1, 3),
            'unit_price' => $price,
        ];
    }
}
