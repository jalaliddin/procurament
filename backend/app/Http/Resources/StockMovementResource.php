<?php

namespace App\Http\Resources;

use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockMovement */
class StockMovementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'warehouse' => $this->whenLoaded('warehouse', fn () => ['id' => $this->warehouse->id, 'name' => $this->warehouse->name]),
            'catalog_item' => $this->whenLoaded('catalogItem', fn () => [
                'id' => $this->catalogItem->id, 'code' => $this->catalogItem->code, 'name' => $this->catalogItem->name,
                'unit' => $this->catalogItem->relationLoaded('unit') ? $this->catalogItem->unit?->short_name : null,
            ]),
            'quantity' => (string) $this->quantity,
            'quantity_change' => (string) $this->quantity_change,
            'reserved_change' => (string) $this->reserved_change,
            'balance_after' => (string) $this->balance_after,
            'reserved_after' => (string) $this->reserved_after,
            'unit_price' => $this->unit_price !== null ? (string) $this->unit_price : null,
            'currency' => $this->currency,
            'reference_type' => $this->reference_type,
            'reference_id' => $this->reference_id,
            'document_number' => $this->document_number,
            'comment' => $this->comment,
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
