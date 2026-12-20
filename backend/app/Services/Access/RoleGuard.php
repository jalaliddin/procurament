<?php

namespace App\Services\Access;

use App\Exceptions\BusinessRuleException;
use App\Models\Role;
use App\Models\User;

/**
 * Huquqlarni oshirib yuborishdan (privilege escalation) himoya:
 * foydalanuvchi faqat o‘zida bor permissionlardan iborat rollarni bera oladi.
 */
class RoleGuard
{
    /** @param array<int, string> $roleNames */
    public function assertAssignable(User $actor, array $roleNames): void
    {
        $actorPermissions = $actor->getAllPermissions()->pluck('name')->all();
        $roles = Role::query()->whereIn('name', $roleNames)->with('permissions')->get();
        foreach ($roles as $role) {
            $missing = $role->permissions->pluck('name')->diff($actorPermissions);
            if ($missing->isNotEmpty()) {
                throw new BusinessRuleException(__('«:role» rolini berish uchun sizda yetarli ruxsat yo‘q.', ['role' => $role->label ?? $role->name]), ['roles' => [__('Ruxsat etilmagan rol tanlandi')]]);
            }
        }
    }

    /** @param array<int, string> $permissions */
    public function assertPermissionsGrantable(User $actor, array $permissions): void
    {
        $missing = collect($permissions)->diff($actor->getAllPermissions()->pluck('name'));
        if ($missing->isNotEmpty()) {
            throw new BusinessRuleException(__('O‘zingizda bo‘lmagan ruxsatlarni rolga berib bo‘lmaydi.'), ['permissions' => [$missing->implode(', ')]]);
        }
    }
}
