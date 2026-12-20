<?php

namespace App\Http\Resources;

use App\Models\PurchaseRequestItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PurchaseRequestItem */
class PurchaseRequestItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'annual_plan_item_id' => $this->annual_plan_item_id,
            'plan_item' => $this->whenLoaded('planItem', fn () => [
                'id' => $this->planItem->id,
                'line_no' => $this->planItem->line_no,
                'name' => $this->planItem->name,
                'approved_quantity' => $this->planItem->approved_quantity !== null ? (string) $this->planItem->approved_quantity : null,
                'approved_unit_price' => $this->planItem->approved_unit_price !== null ? (string) $this->planItem->approved_unit_price : null,
                'approved_amount' => $this->planItem->approved_amount !== null ? (string) $this->planItem->approved_amount : null,
            ]),
            'catalog_item_id' => $this->catalog_item_id,
            'catalog_item' => $this->whenLoaded('catalogItem', fn () => $this->catalogItem ? [
                'id' => $this->catalogItem->id,
                'code' => $this->catalogItem->code,
                'name' => $this->catalogItem->name,
                'specifications_text' => $this->catalogItem->specifications_text ?? null,
            ] : null),
            'name' => $this->name,
            'specifications' => $this->specifications,
            'unit_id' => $this->unit_id,
            'unit' => $this->whenLoaded('unit', fn () => ['id' => $this->unit->id, 'name' => $this->unit->name, 'short_name' => $this->unit->short_name]),
            'quantity' => (string) $this->quantity,
            'unit_price' => (string) $this->unit_price,
            'total_amount' => (string) $this->total_amount,
            'stock_available_quantity' => $this->stock_available_quantity !== null ? (string) $this->stock_available_quantity : null,
            'stock_checked_at' => $this->stock_checked_at?->toIso8601ZuluString(),
            'stock_match_confirmed' => $this->stock_match_confirmed,
            'reserved_quantity' => (string) $this->reserved_quantity,
            'purchase_quantity' => (string) $this->purchase_quantity,
            'purchase_amount' => (string) $this->purchase_amount,
            'exceeds_limit' => $this->exceeds_limit,
            'comment' => $this->comment,
            'reservations' => StockReservationResource::collection($this->whenLoaded('reservations')),
        ];
    }
}
