<?php

namespace App\Http\Resources;

use App\Models\StockReservation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockReservation */
class StockReservationResource extends JsonResource
{
    public const STATUS_LABELS = ['active' => 'Faol', 'issued' => 'Berilgan', 'released' => 'Bekor qilingan'];

    public function toArray(Request $request): array
    {
        $requestItem = $this->relationLoaded('requestItem') ? $this->requestItem : null;
        $pr = $requestItem?->relationLoaded('request') ? $requestItem->request : null;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'status_label' => self::STATUS_LABELS[$this->status] ?? $this->status,
            'warehouse' => $this->whenLoaded('warehouse', fn () => ['id' => $this->warehouse->id, 'name' => $this->warehouse->name]),
            'catalog_item' => $this->whenLoaded('catalogItem', fn () => [
                'id' => $this->catalogItem->id, 'code' => $this->catalogItem->code, 'name' => $this->catalogItem->name,
                'unit' => $this->catalogItem->relationLoaded('unit') ? $this->catalogItem->unit?->short_name : null,
            ]),
            'quantity' => (string) $this->quantity,
            'issued_quantity' => (string) $this->issued_quantity,
            'remaining_quantity' => $this->remainingQuantity(),
            'purchase_request' => $pr ? ['id' => $pr->id, 'number' => $pr->number, 'title' => $pr->title, 'status' => $pr->status->value] : null,
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
