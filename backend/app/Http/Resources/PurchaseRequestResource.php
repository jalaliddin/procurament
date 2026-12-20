<?php

namespace App\Http\Resources;

use App\Models\PurchaseRequest;
use App\Models\RequestStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin PurchaseRequest */
class PurchaseRequestResource extends JsonResource
{
    private array $extra = [];

    public function withExtra(array $extra): static
    {
        $this->extra = $extra;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $status = RequestStatus::map()[$this->status->value] ?? null;

        return array_merge([
            'id' => $this->id,
            'number' => $this->number,
            'request_date' => $this->request_date?->toDateString(),
            'title' => $this->title,
            'justification' => $this->justification,
            'needed_by' => $this->needed_by?->toDateString(),
            'status' => $this->status->value,
            'status_label' => $status['name'] ?? $this->status->value,
            'status_color' => $status['color'] ?? 'gray',
            'is_final' => (bool) ($status['is_final'] ?? false),
            'currency' => $this->currency,
            'total_amount' => (string) $this->total_amount,
            'purchase_amount' => (string) $this->purchase_amount,
            'exceeds_limit' => $this->exceeds_limit,
            'limit_override_reason' => $this->limit_override_reason,
            'organization_id' => $this->organization_id,
            'organization' => $this->whenLoaded('organization', fn () => ['id' => $this->organization->id, 'name' => $this->organization->name]),
            'department_id' => $this->department_id,
            'department' => $this->whenLoaded('department', fn () => ['id' => $this->department->id, 'name' => $this->department->name]),
            'requester' => $this->whenLoaded('requester', fn () => ['id' => $this->requester->id, 'name' => $this->requester->name]),
            'annual_plan_id' => $this->annual_plan_id,
            'annual_plan' => $this->whenLoaded('annualPlan', fn () => [
                'id' => $this->annualPlan->id,
                'title' => $this->annualPlan->title,
                'year' => $this->annualPlan->year,
                'version' => $this->annualPlan->version,
            ]),
            'items_count' => $this->whenCounted('items'),
            'items' => PurchaseRequestItemResource::collection($this->whenLoaded('items')),
            'assignment' => $this->whenLoaded('assignment', fn () => $this->assignment ? [
                'id' => $this->assignment->id,
                'number' => $this->assignment->number,
                'status' => $this->assignment->status->value,
                'status_label' => $this->assignment->status->label(),
                'due_date' => $this->assignment->due_date?->toDateString(),
                'letter_date' => $this->assignment->letter_date?->toDateString(),
                'ssc_organization' => $this->assignment->relationLoaded('sscOrganization') && $this->assignment->sscOrganization
                    ? ['id' => $this->assignment->sscOrganization->id, 'name' => $this->assignment->sscOrganization->name] : null,
                'responsible' => $this->assignment->relationLoaded('responsible') && $this->assignment->responsible
                    ? ['id' => $this->assignment->responsible->id, 'name' => $this->assignment->responsible->name] : null,
            ] : null),
            'approvals' => ApprovalResource::collection($this->whenLoaded('approvals')),
            'submitted_at' => $this->submitted_at?->toIso8601ZuluString(),
            'completed_at' => $this->completed_at?->toIso8601ZuluString(),
            'cancelled_at' => $this->cancelled_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ], $this->extra);
    }
}
