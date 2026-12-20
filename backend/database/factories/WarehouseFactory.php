<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Warehouse> */
class WarehouseFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory()->state(['type' => 'ssc']),
            'name' => 'Ombor '.fake()->unique()->numerify('###'),
            'code' => strtoupper(fake()->unique()->bothify('WH-###??')),
            'is_active' => true,
        ];
    }
}
