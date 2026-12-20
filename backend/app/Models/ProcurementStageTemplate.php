<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProcurementStageTemplate extends Model
{
    protected $attributes = ['is_active' => true];

    protected $fillable = ['name', 'sort_order', 'default_duration_days', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort_order' => 'integer', 'default_duration_days' => 'integer'];
    }
}
