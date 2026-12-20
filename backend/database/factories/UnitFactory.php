<?php

namespace Database\Factories;

use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Unit> */
class UnitFactory extends Factory
{
    public function definition(): array
    {
        $short = fake()->unique()->lexify('u???');

        return ['name' => 'Birlik '.$short, 'short_name' => $short, 'code' => fake()->unique()->numerify('9###'), 'is_active' => true];
    }
}
