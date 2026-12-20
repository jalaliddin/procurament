<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ImportBatch extends Model
{
    protected $fillable = [
        'type', 'target_type', 'target_id', 'user_id', 'original_name', 'file_path', 'status', 'total_rows',
        'valid_rows', 'error_rows', 'duplicate_rows', 'imported_rows', 'skipped_rows', 'failed_rows', 'options',
        'error_message', 'completed_at',
    ];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['options' => 'array', 'completed_at' => 'datetime', 'user_id' => 'integer', 'target_id' => 'integer'];
    }

    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class)->orderBy('row_number');
    }

    public function target(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
