<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnnualPlanVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['annual_plan_id', 'version', 'snapshot', 'total_amount', 'approved_by', 'approved_at'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'approved_at' => 'datetime', 'total_amount' => 'decimal:2'];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }
}
