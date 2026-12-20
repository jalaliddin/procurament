<?php

namespace App\Http\Resources;

use App\Models\Attachment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;

/** @mixin Attachment */
class AttachmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $types = config('procurement.attachments.document_types');

        return [
            'id' => $this->id,
            'document_type' => $this->document_type,
            'document_type_label' => $types[$this->document_type] ?? $this->document_type,
            'title' => $this->title,
            'original_name' => $this->original_name,
            'mime_type' => $this->mime_type,
            'size' => $this->size,
            'version' => $this->version,
            'is_current' => $this->is_current,
            'is_system' => in_array($this->document_type, config('procurement.attachments.system_types', []), true),
            'uploader' => $this->whenLoaded('uploader', fn () => ['id' => $this->uploader->id, 'name' => $this->uploader->name]),
            'can_delete' => $this->when($this->relationLoaded('attachable') && $this->is_current, fn () => $request->user() !== null
                && Gate::forUser($request->user())->allows('deleteAttachment', [$this->attachable, $this->resource])),
            'download_url' => url("/api/v1/attachments/{$this->id}/download"),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
