<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WorkflowTransition extends Model
{
    protected $attributes = ['is_active' => true];

    protected $fillable = ['entity', 'from_status', 'action', 'to_status', 'permission', 'requires_comment', 'is_active', 'label', 'sort_order'];

    protected function casts(): array
    {
        return ['requires_comment' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }
}
