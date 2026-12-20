<?php

namespace App\Http\Resources;

use App\Models\ActivityLog;
use App\Support\StatusLabels;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Lang;

/** @mixin ActivityLog */
class ActivityLogResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $entity = $this->subject_type;

        return [
            'id' => $this->id,
            'action' => $this->action,
            'action_label' => Lang::has('activity.'.$this->action) ? __('activity.'.$this->action) : $this->action,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'context_type' => $this->context_type,
            'context_id' => $this->context_id,
            'old_status' => $this->old_status,
            'new_status' => $this->new_status,
            'old_status_label' => StatusLabels::label($entity, $this->old_status),
            'new_status_label' => StatusLabels::label($entity, $this->new_status),
            'comment' => $this->comment,
            'properties' => $this->properties,
            'causer' => $this->whenLoaded('causer', fn () => $this->causer ? ['id' => $this->causer->id, 'name' => $this->causer->name] : null),
            'ip_address' => $this->when($request->user()?->can('audit.view'), $this->ip_address),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
