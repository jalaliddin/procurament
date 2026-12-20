<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Department> */
class DepartmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => 'Bo‘lim '.fake()->unique()->numberBetween(1000, 999999),
            'code' => 'D'.fake()->unique()->numberBetween(1000, 999999),
            'is_active' => true,
        ];
    }
}
