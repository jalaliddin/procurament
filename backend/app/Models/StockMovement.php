<?php

namespace App\Models;

use App\Enums\StockMovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/** Ombor jurnali yozuvi — o‘zgarmas. */
class StockMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'number', 'warehouse_id', 'catalog_item_id', 'type', 'quantity', 'quantity_change', 'reserved_change',
        'balance_after', 'reserved_after', 'unit_price', 'currency', 'reference_type', 'reference_id',
        'document_number', 'comment', 'user_id',
    ];

    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'quantity' => 'decimal:3',
            'quantity_change' => 'decimal:3',
            'reserved_change' => 'decimal:3',
            'balance_after' => 'decimal:3',
            'reserved_after' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Ombor jurnalini o‘zgartirib bo‘lmaydi.'));
        static::deleting(fn () => throw new LogicException('Ombor jurnalini o‘chirib bo‘lmaydi.'));
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class)->withTrashed();
    }

    public function catalogItem(): BelongsTo
    {
        return $this->belongsTo(CatalogItem::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }
}
