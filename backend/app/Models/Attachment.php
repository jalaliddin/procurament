<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class Attachment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'attachable_type', 'attachable_id', 'document_type', 'title', 'original_name', 'disk', 'path',
        'mime_type', 'size', 'checksum', 'version', 'previous_id', 'is_current', 'uploaded_by',
    ];

    protected $hidden = ['path', 'disk'];

    protected function casts(): array
    {
        return ['is_current' => 'boolean', 'size' => 'integer', 'version' => 'integer'];
    }

    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }

    public function previous(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_id')->withTrashed();
    }
}
