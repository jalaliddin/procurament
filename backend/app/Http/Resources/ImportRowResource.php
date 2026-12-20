<?php

namespace App\Http\Resources;

use App\Models\ImportRow;
use App\Services\Import\ImportService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ImportRow */
class ImportRowResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'row_number' => $this->row_number,
            'status' => $this->status,
            'status_label' => ImportService::ROW_STATUS_LABELS[$this->status] ?? $this->status,
            'decision' => $this->decision,
            'raw' => $this->data['raw'] ?? [],
            'values' => $this->data['values'] ?? [],
            'errors' => $this->errors ?? [],
            'message' => $this->message,
        ];
    }
}
