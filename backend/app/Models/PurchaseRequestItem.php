<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseRequestItem extends Model
{
    protected $fillable = [
        'purchase_request_id', 'annual_plan_item_id', 'catalog_item_id', 'name', 'specifications', 'unit_id',
        'quantity', 'unit_price', 'total_amount', 'stock_available_quantity', 'stock_checked_at',
        'stock_match_confirmed', 'reserved_quantity', 'purchase_quantity', 'purchase_amount', 'exceeds_limit', 'comment',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'stock_available_quantity' => 'decimal:3',
            'reserved_quantity' => 'decimal:3',
            'purchase_quantity' => 'decimal:3',
            'purchase_amount' => 'decimal:2',
            'stock_checked_at' => 'datetime',
            'stock_match_confirmed' => 'boolean',
            'exceeds_limit' => 'boolean',
            'purchase_request_id' => 'integer',
            'annual_plan_item_id' => 'integer',
            'catalog_item_id' => 'integer',
            'unit_id' => 'integer',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class, 'purchase_request_id');
    }

    public function planItem(): BelongsTo
    {
        return $this->belongsTo(AnnualPlanItem::class, 'annual_plan_item_id');
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class)->withTrashed();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }
}
