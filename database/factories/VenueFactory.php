<?php

namespace Database\Factories;

use App\Models\Venue;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Venue>
 */
class VenueFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company().' Badminton Arena',
            'city' => fake()->city(),
            'address' => fake()->streetAddress(),
            'open_time' => '06:00:00',
            'close_time' => '22:00:00',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
