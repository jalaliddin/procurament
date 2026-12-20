<?php

namespace App\Services\Procurement;

use App\Models\User;
use App\Services\Access\DataScope;
use Illuminate\Support\Collection;

/** Topshiriq/bosqichga mas’ul qilib biriktirish mumkin bo‘lgan SSC xodimlari. */
class SscStaffService
{
    public function __construct(private readonly DataScope $scope) {}

    /**
     * Shu SSC tashkiloti (yoki uning quyi bo‘linmasi) xodimi, faol, `procurement.manage` huquqi bor va
     * topshiriqni ko‘ra oladigan foydalanuvchilar. Tizim administratori (scope.all) SSC xodimi hisoblanmaydi.
     *
     * @return Collection<int, User>
     */
    public function eligible(int $sscOrganizationId): Collection
    {
        return User::query()
            ->permission('procurement.manage')
            ->where('is_active', true)
            ->whereIn('organization_id', $this->scope->descendantIds($sscOrganizationId))
            ->with('organization:id,name')
            ->orderBy('name')
            ->get()
            ->filter(fn (User $u) => $this->scope->canAccessOrganization($u, $sscOrganizationId))
            ->values();
    }

    public function isEligible(int $userId, int $sscOrganizationId): bool
    {
        $user = User::query()->whereKey($userId)->where('is_active', true)->first();

        return $user !== null
            && in_array((int) $user->organization_id, $this->scope->descendantIds($sscOrganizationId), true)
            && $user->can('procurement.manage')
            && $this->scope->canAccessOrganization($user, $sscOrganizationId);
    }
}
