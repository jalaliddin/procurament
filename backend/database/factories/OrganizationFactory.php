<?php

namespace Database\Factories;

use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Organization> */
class OrganizationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'Tashkilot '.fake()->unique()->numberBetween(1000, 999999),
            'code' => 'ORG'.fake()->unique()->numberBetween(1000, 999999),
            'type' => 'subsidiary',
            'is_active' => true,
        ];
    }

    public function head(): static
    {
        return $this->state(['type' => 'head']);
    }

    public function ssc(): static
    {
        return $this->state(['type' => 'ssc']);
    }
}
