<?php

namespace App\Http\Resources;

use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Warehouse */
class WarehouseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization_id' => $this->organization_id,
            'organization' => $this->whenLoaded('organization', fn () => ['id' => $this->organization->id, 'name' => $this->organization->name]),
            'name' => $this->name,
            'code' => $this->code,
            'address' => $this->address,
            'manager_id' => $this->manager_id,
            'manager' => $this->whenLoaded('manager', fn () => $this->manager ? ['id' => $this->manager->id, 'name' => $this->manager->name] : null),
            'is_active' => $this->is_active,
            'items_count' => $this->whenHas('items_count', fn () => (int) $this->items_count),
            'can_manage_stock' => $request->user()?->can('manageStock', $this->resource) ?? false,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
