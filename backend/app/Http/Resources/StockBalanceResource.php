<?php

namespace App\Http\Resources;

use App\Models\StockBalance;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockBalance */
class StockBalanceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $item = $this->whenLoaded('catalogItem');

        return [
            'id' => $this->id,
            'warehouse_id' => $this->warehouse_id,
            'warehouse' => $this->whenLoaded('warehouse', fn () => ['id' => $this->warehouse->id, 'name' => $this->warehouse->name, 'code' => $this->warehouse->code]),
            'catalog_item_id' => $this->catalog_item_id,
            'catalog_item' => $this->whenLoaded('catalogItem', fn () => [
                'id' => $this->catalogItem->id,
                'code' => $this->catalogItem->code,
                'name' => $this->catalogItem->name,
                'specifications_text' => $this->catalogItem->specificationsText(),
                'category' => $this->catalogItem->relationLoaded('category') && $this->catalogItem->category ? $this->catalogItem->category->name : null,
                'unit' => $this->catalogItem->relationLoaded('unit') ? $this->catalogItem->unit?->short_name : null,
            ]),
            'quantity' => (string) $this->quantity,
            'reserved_quantity' => (string) $this->reserved_quantity,
            'available_quantity' => $this->availableQuantity(),
            'last_unit_price' => $this->last_unit_price !== null ? (string) $this->last_unit_price : null,
            'total_value' => $this->last_unit_price !== null ? Money::multiply((string) $this->quantity, (string) $this->last_unit_price) : null,
            'currency' => $this->currency,
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
