<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProcurementStageLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['procurement_stage_id', 'user_id', 'action', 'old_status', 'new_status', 'changes', 'comment'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'created_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
