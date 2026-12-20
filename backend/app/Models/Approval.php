<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Approval extends Model
{
    public const UPDATED_AT = null;

    public const STAGES = ['department_head' => 'Bo‘lim boshlig‘i', 'procurement' => 'Xaridlar bo‘limi', 'management' => 'Rahbariyat'];

    protected $fillable = ['approvable_type', 'approvable_id', 'stage', 'decision', 'user_id', 'comment'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
