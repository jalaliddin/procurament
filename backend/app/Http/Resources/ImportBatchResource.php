<?php

namespace App\Http\Resources;

use App\Models\ImportBatch;
use App\Services\Import\ImportService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ImportBatch */
class ImportBatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'target_type' => $this->target_type,
            'target_id' => $this->target_id,
            'target_label' => $this->whenLoaded('target', fn () => $this->target ? app(ImportService::class)->importer($this->type)->targetLabel($this->target) : null),
            'status' => $this->status,
            'status_label' => ImportService::STATUS_LABELS[$this->status] ?? $this->status,
            'original_name' => $this->original_name,
            'total_rows' => $this->total_rows,
            'valid_rows' => $this->valid_rows,
            'error_rows' => $this->error_rows,
            'duplicate_rows' => $this->duplicate_rows,
            'imported_rows' => $this->imported_rows,
            'skipped_rows' => $this->skipped_rows,
            'failed_rows' => $this->failed_rows,
            'duplicate_strategy' => $this->options['duplicate_strategy'] ?? null,
            'summary' => $this->options['summary'] ?? null,
            'result' => $this->options['result'] ?? null,
            'error_message' => $this->error_message,
            'user' => $this->whenLoaded('user', fn () => ['id' => $this->user->id, 'name' => $this->user->name]),
            'can_manage' => $request->user()?->id === $this->user_id,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'completed_at' => $this->completed_at?->toIso8601ZuluString(),
        ];
    }
}
