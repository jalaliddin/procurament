<?php

namespace Database\Factories;

use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CatalogItem> */
class CatalogItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('IT-#####')),
            'name' => ucfirst(fake()->unique()->words(3, true)),
            'type' => 'goods',
            'category_id' => Category::factory(),
            'unit_id' => Unit::factory(),
            'specifications' => [['name' => 'Rang', 'value' => 'Qora']],
            'is_active' => true,
        ];
    }
}
