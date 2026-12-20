<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockBalance extends Model
{
    protected $fillable = ['warehouse_id', 'catalog_item_id', 'quantity', 'reserved_quantity', 'last_unit_price', 'currency'];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'reserved_quantity' => 'decimal:3',
            'last_unit_price' => 'decimal:2',
            'warehouse_id' => 'integer',
            'catalog_item_id' => 'integer',
        ];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class)->withTrashed();
    }

    public function availableQuantity(): string
    {
        return Money::sub((string) $this->quantity, (string) $this->reserved_quantity, Money::QUANTITY_SCALE);
    }
}
