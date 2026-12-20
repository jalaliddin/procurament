<?php

namespace App\Http\Resources;

use App\Models\CatalogItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CatalogItem */
class CatalogItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'type' => $this->type?->value,
            'type_label' => $this->type?->label(),
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => ['id' => $this->category->id, 'name' => $this->category->name]),
            'unit_id' => $this->unit_id,
            'unit' => $this->whenLoaded('unit', fn () => ['id' => $this->unit->id, 'name' => $this->unit->name, 'short_name' => $this->unit->short_name]),
            'description' => $this->description,
            'specifications' => $this->specifications ?? [],
            'specifications_text' => $this->specificationsText(),
            'is_active' => $this->is_active,
            'stock_available' => $this->when(isset($this->stock_available), fn () => $this->stock_available),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
