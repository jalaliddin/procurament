<?php

namespace Database\Factories;

use App\Models\AnnualPlan;
use App\Models\AnnualPlanItem;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AnnualPlanItem> */
class AnnualPlanItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'annual_plan_id' => AnnualPlan::factory(),
            'line_no' => 1,
            'name' => ucfirst(fake()->words(3, true)),
            'type' => 'goods',
            'unit_id' => Unit::factory(),
            'quantity' => '10.000',
            'unit_price' => '1000.00',
            'total_amount' => '10000.00',
            'currency' => 'UZS',
            'status' => 'new',
        ];
    }
}
