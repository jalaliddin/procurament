<?php

namespace App\Http\Resources;

use App\Models\ProcurementStageTemplate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProcurementStageTemplate */
class ProcurementStageTemplateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'sort_order' => $this->sort_order,
            'default_duration_days' => $this->default_duration_days,
            'is_active' => $this->is_active,
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
