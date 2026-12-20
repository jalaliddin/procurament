<?php

namespace App\Http\Resources;

use App\Models\AnnualPlan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AnnualPlan */
class AnnualPlanResource extends JsonResource
{
    private array $extra = [];

    /** Detail sahifasi uchun: ruxsatlar va mavjud workflow amallari. */
    public function withExtra(array $extra): static
    {
        $this->extra = $extra;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return array_merge([
            'id' => $this->id,
            'title' => $this->title,
            'year' => $this->year,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'status_color' => $this->status->color(),
            'version' => $this->version,
            'currency' => $this->currency,
            'total_amount' => (string) $this->total_amount,
            'approved_total_amount' => $this->approved_total_amount !== null ? (string) $this->approved_total_amount : null,
            'organization_id' => $this->organization_id,
            'organization' => $this->whenLoaded('organization', fn () => ['id' => $this->organization->id, 'name' => $this->organization->name]),
            'department_id' => $this->department_id,
            'department' => $this->whenLoaded('department', fn () => ['id' => $this->department->id, 'name' => $this->department->name]),
            'creator' => $this->whenLoaded('creator', fn () => ['id' => $this->creator->id, 'name' => $this->creator->name]),
            'approver' => $this->whenLoaded('approver', fn () => $this->approver ? ['id' => $this->approver->id, 'name' => $this->approver->name] : null),
            'items_count' => $this->whenCounted('items'),
            'submitted_at' => $this->submitted_at?->toIso8601ZuluString(),
            'approved_at' => $this->approved_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ], $this->extra);
    }
}
