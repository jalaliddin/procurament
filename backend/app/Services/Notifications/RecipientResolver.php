<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Services\Access\DataScope;
use Illuminate\Support\Collection;

/** Kimga bildirishnoma yuborilishi: permission + ko‘rish doirasi (rol nomi emas). */
class RecipientResolver
{
    public function __construct(private readonly DataScope $scope) {}

    /** @return Collection<int, User> */
    public function withPermission(string $permission, int $organizationId, ?int $departmentId = null): Collection
    {
        return User::query()->permission($permission)->where('is_active', true)->get()
            ->filter(fn (User $u) => $departmentId
                ? $this->scope->canAccessDepartment($u, $organizationId, $departmentId)
                : $this->scope->canAccessOrganization($u, $organizationId))
            ->values();
    }

    /** @return Collection<int, User> */
    public function users(array $ids): Collection
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));

        return $ids ? User::query()->whereIn('id', $ids)->where('is_active', true)->get() : collect();
    }
}
