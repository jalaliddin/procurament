<?php

namespace App\Http\Resources;

use App\Enums\AssignmentStatus;
use App\Models\ProcurementAssignment;
use App\Models\RequestStatus;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProcurementAssignment */
class ProcurementAssignmentResource extends JsonResource
{
    /** @var array<string, mixed> */
    private array $extra = [];

    public function withExtra(array $extra): static
    {
        $this->extra = $extra;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $delay = $this->delayDays();
        $statuses = RequestStatus::map();
        $pr = $this->relationLoaded('request') ? $this->request : null;

        return array_merge([
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_final' => in_array($this->status, [AssignmentStatus::Completed, AssignmentStatus::Cancelled], true),
            'letter_number' => $this->letter_number,
            'letter_date' => $this->letter_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'delay_days' => $delay,
            'is_overdue' => $delay > 0,
            'total_amount' => $this->total_amount,
            'currency' => $this->currency,
            'ssc_organization' => $this->whenLoaded('sscOrganization', fn () => $this->sscOrganization ? ['id' => $this->sscOrganization->id, 'name' => $this->sscOrganization->name] : null),
            'responsible' => $this->whenLoaded('responsible', fn () => $this->responsible ? ['id' => $this->responsible->id, 'name' => $this->responsible->name] : null),
            'acceptor' => $this->whenLoaded('acceptor', fn () => $this->acceptor ? ['id' => $this->acceptor->id, 'name' => $this->acceptor->name] : null),
            'accepted_at' => $this->accepted_at?->toIso8601ZuluString(),
            'completed_at' => $this->completed_at?->toIso8601ZuluString(),
            'stages_total' => $this->whenHas('stages_total', fn () => (int) $this->stages_total),
            'stages_done' => $this->whenHas('stages_done', fn () => (int) $this->stages_done),
            'stages_overdue' => $this->whenHas('stages_overdue', fn () => (int) $this->stages_overdue),
            'current_stage' => $this->whenHas('current_stage', fn () => $this->current_stage),
            'request' => $this->when($pr !== null, fn () => [
                'id' => $pr->id,
                'number' => $pr->number,
                'title' => $pr->title,
                'justification' => $pr->justification,
                'status' => $pr->status->value,
                'status_label' => $statuses[$pr->status->value]['name'] ?? $pr->status->value,
                'status_color' => $statuses[$pr->status->value]['color'] ?? 'gray',
                'request_date' => $pr->request_date?->toDateString(),
                'needed_by' => $pr->needed_by?->toDateString(),
                'total_amount' => $pr->total_amount,
                'purchase_amount' => $pr->purchase_amount,
                'organization' => $pr->relationLoaded('organization') && $pr->organization ? ['id' => $pr->organization->id, 'name' => $pr->organization->name] : null,
                'department' => $pr->relationLoaded('department') && $pr->department ? ['id' => $pr->department->id, 'name' => $pr->department->name] : null,
                'requester' => $pr->relationLoaded('requester') && $pr->requester ? ['id' => $pr->requester->id, 'name' => $pr->requester->name] : null,
            ]),
            'stages' => ProcurementStageResource::collection($this->whenLoaded('stages')),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ], $this->extra);
    }
}
