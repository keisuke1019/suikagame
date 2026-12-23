<?php

namespace Database\Factories;

use App\Enums\ReservationStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<\App\Models\Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'code' => 'R-'.Str::upper(Str::random(6)),
            'pickup_date' => now()->addDay()->toDateString(),
            'pickup_slot' => '12:00',
            'status' => ReservationStatus::Pending,
            'total_amount' => 0,
        ];
    }
}
