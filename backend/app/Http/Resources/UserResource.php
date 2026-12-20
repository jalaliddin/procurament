<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /** Joriy foydalanuvchi uchun (permissionlar bilan) */
    public bool $withPermissions = false;

    public function withPermissions(): static
    {
        $this->withPermissions = true;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'position' => $this->position,
            'organization_id' => $this->organization_id,
            'department_id' => $this->department_id,
            'organization' => $this->whenLoaded('organization', fn () => $this->organization ? ['id' => $this->organization->id, 'name' => $this->organization->name, 'type' => $this->organization->type] : null),
            'department' => $this->whenLoaded('department', fn () => $this->department ? ['id' => $this->department->id, 'name' => $this->department->name] : null),
            'include_descendants' => $this->include_descendants,
            'extra_organizations' => $this->whenLoaded('extraOrganizations', fn () => $this->extraOrganizations->map(fn ($o) => [
                'id' => $o->id, 'name' => $o->name, 'include_descendants' => (bool) $o->pivot->include_descendants,
            ])),
            'is_active' => $this->is_active,
            'last_login_at' => $this->last_login_at?->toIso8601ZuluString(),
            'roles' => $this->whenLoaded('roles', fn () => $this->roles->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'label' => $r->label ?? $r->name])),
            'permissions' => $this->when($this->withPermissions, fn () => $this->getAllPermissions()->pluck('name')->values()),
            'telegram_linked' => $this->when($this->withPermissions, fn () => (bool) $this->telegramAccount?->isLinked()),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
