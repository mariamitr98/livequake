<?php

namespace Database\Factories;

use App\Models\Earthquake;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Earthquake>
 */
class EarthquakeFactory extends Factory
{
    protected $model = Earthquake::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'usgs_id' => 'us7000'.fake()->unique()->numerify('#####'),
            'magnitude' => fake()->randomFloat(2, 1.0, 7.5),
            'place' => fake()->randomElement([
                '120 km SSE of Tokyo, Japan',
                '45 km N of Crete, Greece',
                'Southern California',
                '12 km WSW of Athens, Greece',
            ]),
            'latitude' => fake()->latitude(),
            'longitude' => fake()->longitude(),
            'depth' => fake()->randomFloat(2, 0.5, 700),
            'occurred_at' => CarbonImmutable::now()->subMinutes(fake()->numberBetween(1, 1440)),
            'usgs_updated_at' => CarbonImmutable::now(),
            'tsunami' => fake()->boolean(5),
            'significance' => fake()->numberBetween(0, 1000),
            'status' => fake()->randomElement(['reviewed', 'automatic', 'confirmed']),
            'url' => fake()->url(),
        ];
    }

    /**
     * An event that was felt by a large number of people.
     */
    public function significant(): static
    {
        return $this->state(fn (array $attributes): array => [
            'significance' => fake()->numberBetween(600, 1000),
            'magnitude' => fake()->randomFloat(2, 6.0, 8.0),
        ]);
    }

    /**
     * An event that triggered a tsunami flag.
     */
    public function tsunami(): static
    {
        return $this->state(fn (array $attributes): array => [
            'tsunami' => true,
        ]);
    }
}
