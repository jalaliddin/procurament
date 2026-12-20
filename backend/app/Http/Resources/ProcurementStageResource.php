<?php

namespace App\Http\Resources;

use App\Models\ProcurementStage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProcurementStage */
class ProcurementStageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $delay = $this->delayDays();

        return [
            'id' => $this->id,
            'procurement_assignment_id' => $this->procurement_assignment_id,
            'template_id' => $this->template_id,
            'name' => $this->name,
            'sort_order' => $this->sort_order,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'is_done' => $this->status->isDone(),
            'started_at' => $this->started_at?->toDateString(),
            'planned_end_date' => $this->planned_end_date?->toDateString(),
            'actual_end_date' => $this->actual_end_date?->toDateString(),
            'delay_days' => $delay,
            'is_overdue' => $delay > 0,
            'responsible' => $this->whenLoaded('responsible', fn () => $this->responsible ? ['id' => $this->responsible->id, 'name' => $this->responsible->name] : null),
            'responsible_id' => $this->responsible_id,
            'comment' => $this->comment,
            'attachments_count' => $this->whenCounted('attachments'),
            'comments_count' => $this->whenCounted('comments'),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
