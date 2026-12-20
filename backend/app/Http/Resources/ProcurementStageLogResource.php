<?php

namespace App\Http\Resources;

use App\Models\ProcurementStageLog;
use App\Support\StatusLabels;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProcurementStageLog */
class ProcurementStageLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'old_status' => $this->old_status,
            'new_status' => $this->new_status,
            'old_status_label' => StatusLabels::label('procurement_stage', $this->old_status),
            'new_status_label' => StatusLabels::label('procurement_stage', $this->new_status),
            'changes' => $this->changes,
            'comment' => $this->comment,
            'user' => $this->whenLoaded('user', fn () => $this->user ? ['id' => $this->user->id, 'name' => $this->user->name] : null),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
