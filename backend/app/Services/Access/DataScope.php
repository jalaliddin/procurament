<?php

namespace App\Services\Access;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * Foydalanuvchining ma’lumot ko‘rish doirasi (tashkilot + bo‘lim).
 * Ro‘yxatlar, policy’lar, dashboard va hisobotlar shu xizmatdan foydalanadi.
 */
class DataScope
{
    public const TREE_CACHE_KEY = 'organizations.tree';

    /** @var array<int, array<int>|null> */
    private array $memo = [];

    /** null — cheklovsiz (barcha tashkilotlar). */
    public function organizationIds(User $user): ?array
    {
        if ($user->can('scope.all')) {
            return null;
        }

        return $this->memo[$user->id] ??= $this->computeOrganizationIds($user);
    }

    public function canAccessOrganization(User $user, ?int $organizationId): bool
    {
        if ($organizationId === null) {
            return false;
        }
        $ids = $this->organizationIds($user);

        return $ids === null || in_array($organizationId, $ids, true);
    }

    /** Foydalanuvchi faqat o‘z bo‘limini ko‘radimi? Ha bo‘lsa — bo‘lim ID (yoki 0, bo‘limsiz). */
    public function departmentRestriction(User $user): ?int
    {
        if ($user->can('scope.all') || $user->can('scope.organization')) {
            return null;
        }

        return (int) ($user->department_id ?? 0);
    }

    /**
     * Tashkilot va bo‘lim bo‘yicha cheklov. $ownerColumn berilsa, foydalanuvchining
     * o‘zi yaratgan yozuvlari ham ko‘rinadi.
     */
    public function apply(Builder $query, User $user, string $orgColumn = 'organization_id', ?string $deptColumn = 'department_id', ?string $ownerColumn = null): Builder
    {
        $orgIds = $this->organizationIds($user);
        $dept = $deptColumn ? $this->departmentRestriction($user) : null;

        if ($orgIds === null && $dept === null) {
            return $query;
        }

        return $query->where(function ($q) use ($orgIds, $dept, $orgColumn, $deptColumn, $ownerColumn, $user) {
            $q->where(function ($inner) use ($orgIds, $dept, $orgColumn, $deptColumn) {
                if ($orgIds !== null) {
                    $inner->whereIn($orgColumn, $orgIds ?: [0]);
                }
                if ($dept !== null) {
                    $inner->where($deptColumn, $dept);
                }
            });
            if ($ownerColumn) {
                $q->orWhere($ownerColumn, $user->id);
            }
        });
    }

    public function canAccessDepartment(User $user, int $organizationId, ?int $departmentId): bool
    {
        if (! $this->canAccessOrganization($user, $organizationId)) {
            return false;
        }
        $restriction = $this->departmentRestriction($user);

        return $restriction === null || ($departmentId !== null && $restriction === $departmentId);
    }

    /** @return array<int> o‘zi va barcha quyi tashkilotlar */
    public function descendantIds(int $organizationId): array
    {
        $children = $this->childrenMap();
        $result = [$organizationId];
        $stack = [$organizationId];
        while ($stack) {
            $current = array_pop($stack);
            foreach ($children[$current] ?? [] as $child) {
                if (! in_array($child, $result, true)) {
                    $result[] = $child;
                    $stack[] = $child;
                }
            }
        }

        return $result;
    }

    /** @return array<int> ota tashkilotlar (yaqinidan boshlab) */
    public function ancestorIds(int $organizationId): array
    {
        $parents = Cache::remember(self::TREE_CACHE_KEY.'.parents', 600, fn () => Organization::withTrashed()->pluck('parent_id', 'id')->all());
        $result = [];
        $current = $parents[$organizationId] ?? null;
        while ($current && ! in_array($current, $result, true)) {
            $result[] = (int) $current;
            $current = $parents[$current] ?? null;
        }

        return $result;
    }

    public static function flushTree(): void
    {
        Cache::forget(self::TREE_CACHE_KEY);
        Cache::forget(self::TREE_CACHE_KEY.'.parents');
    }

    private function computeOrganizationIds(User $user): array
    {
        $ids = $user->include_descendants
            ? $this->descendantIds($user->organization_id)
            : [$user->organization_id];

        foreach ($user->extraOrganizations as $org) {
            $ids = array_merge($ids, $org->pivot->include_descendants ? $this->descendantIds($org->id) : [$org->id]);
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** @return array<int, array<int>> */
    private function childrenMap(): array
    {
        return Cache::remember(self::TREE_CACHE_KEY, 600, function () {
            $map = [];
            foreach (Organization::query()->whereNotNull('parent_id')->get(['id', 'parent_id']) as $org) {
                $map[$org->parent_id][] = $org->id;
            }

            return $map;
        });
    }
}
