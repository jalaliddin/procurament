<?php

namespace Database\Factories;

use App\Models\AnnualPlan;
use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AnnualPlan> */
class AnnualPlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'department_id' => Department::factory(),
            'organization_id' => fn (array $a) => Department::query()->find($a['department_id'])->organization_id,
            'year' => (int) now()->year,
            'title' => 'Yillik talabnoma',
            'status' => 'draft',
            'version' => 0,
            'currency' => 'UZS',
            'total_amount' => '0.00',
            'created_by' => User::factory(),
        ];
    }
}
