<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ImportRow extends Model
{
    public $timestamps = false;

    protected $fillable = ['import_batch_id', 'row_number', 'data', 'status', 'decision', 'errors', 'message'];

    protected function casts(): array
    {
        return ['data' => 'array', 'errors' => 'array'];
    }
}
