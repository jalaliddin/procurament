<?php

namespace App\Models;

use App\Enums\ItemType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CatalogItem extends Model
{
    use HasFactory, SoftDeletes;

    protected $attributes = ['is_active' => true];

    protected $fillable = ['code', 'name', 'type', 'category_id', 'unit_id', 'description', 'specifications', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return [
            'type' => ItemType::class,
            'specifications' => 'array',
            'is_active' => 'boolean',
            'category_id' => 'integer',
            'unit_id' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function stockBalances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    /** Texnik xususiyatlarni o‘qiladigan matnga aylantirish. */
    public function specificationsText(): string
    {
        return collect($this->specifications ?? [])
            ->map(fn ($s) => trim(($s['name'] ?? '').': '.($s['value'] ?? ''), ': '))
            ->filter()
            ->implode('; ');
    }
}
