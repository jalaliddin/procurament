<?php

namespace App\Http\Resources;

use App\Models\Approval;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Approval */
class ApprovalResource extends JsonResource
{
    private const DECISIONS = ['approved' => 'Tasdiqlandi', 'returned' => 'Qaytarildi', 'rejected' => 'Rad etildi'];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'stage' => $this->stage,
            'stage_label' => Approval::STAGES[$this->stage] ?? $this->stage,
            'decision' => $this->decision,
            'decision_label' => self::DECISIONS[$this->decision] ?? $this->decision,
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name, 'position' => $this->user->position]),
            'comment' => $this->comment,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
