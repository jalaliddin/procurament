<?php

namespace App\Http\Resources;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Organization */
class OrganizationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'parent_id' => $this->parent_id,
            'parent' => $this->whenLoaded('parent', fn () => $this->parent ? ['id' => $this->parent->id, 'name' => $this->parent->name] : null),
            'name' => $this->name,
            'short_name' => $this->short_name,
            'code' => $this->code,
            'type' => $this->type,
            'type_label' => Organization::TYPES[$this->type] ?? $this->type,
            'tin' => $this->tin,
            'address' => $this->address,
            'phone' => $this->phone,
            'is_active' => $this->is_active,
            'children_count' => $this->whenCounted('children'),
            'departments_count' => $this->whenCounted('departments'),
            'users_count' => $this->whenCounted('users'),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
