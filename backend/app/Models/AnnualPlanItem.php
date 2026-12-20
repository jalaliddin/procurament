<?php

namespace App\Models;

use App\Enums\ItemType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnnualPlanItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'annual_plan_id', 'line_no', 'catalog_item_id', 'name', 'type', 'category_id', 'unit_id', 'specifications',
        'quantity', 'unit_price', 'total_amount', 'approved_quantity', 'approved_unit_price', 'approved_amount',
        'currency', 'justification', 'expected_month', 'status',
    ];

    protected function casts(): array
    {
        return [
            'type' => ItemType::class,
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'approved_quantity' => 'decimal:3',
            'approved_unit_price' => 'decimal:2',
            'approved_amount' => 'decimal:2',
            'expected_month' => 'integer',
            'line_no' => 'integer',
            'annual_plan_id' => 'integer',
            'catalog_item_id' => 'integer',
            'unit_id' => 'integer',
            'category_id' => 'integer',
        ];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(AnnualPlan::class, 'annual_plan_id');
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class)->withTrashed();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function requestItems(): HasMany
    {
        return $this->hasMany(PurchaseRequestItem::class);
    }

    public function isApproved(): bool
    {
        return $this->approved_quantity !== null;
    }
}
