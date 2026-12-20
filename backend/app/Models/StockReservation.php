<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockReservation extends Model
{
    protected $fillable = ['warehouse_id', 'catalog_item_id', 'purchase_request_item_id', 'quantity', 'issued_quantity', 'status', 'user_id'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'issued_quantity' => 'decimal:3', 'purchase_request_item_id' => 'integer'];
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class)->withTrashed();
    }

    public function requestItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequestItem::class, 'purchase_request_item_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function remainingQuantity(): string
    {
        return Money::sub((string) $this->quantity, (string) $this->issued_quantity, Money::QUANTITY_SCALE);
    }
}
