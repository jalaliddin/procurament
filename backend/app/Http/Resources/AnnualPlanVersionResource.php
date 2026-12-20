<?php

namespace App\Http\Resources;

use App\Models\AnnualPlanVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AnnualPlanVersion */
class AnnualPlanVersionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'version' => $this->version,
            'total_amount' => (string) $this->total_amount,
            'items_count' => count($this->snapshot['items'] ?? []),
            'approver' => $this->whenLoaded('approver', fn () => $this->approver ? ['id' => $this->approver->id, 'name' => $this->approver->name] : null),
            'approved_at' => $this->approved_at?->toIso8601ZuluString(),
            'snapshot' => $this->when($request->route('version') !== null, fn () => $this->snapshot),
        ];
    }
}
