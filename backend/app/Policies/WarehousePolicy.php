<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Warehouse;
use App\Services\Access\DataScope;

class WarehousePolicy
{
    public function __construct(private readonly DataScope $scope) {}

    public function viewAny(User $user): bool
    {
        return $user->can('warehouses.view') || $user->can('stock.view');
    }

    public function view(User $user, Warehouse $warehouse): bool
    {
        return $this->viewAny($user) && $this->scope->canAccessOrganization($user, $warehouse->organization_id);
    }

    public function create(User $user): bool
    {
        return $user->can('warehouses.manage');
    }

    public function update(User $user, Warehouse $warehouse): bool
    {
        return $user->can('warehouses.manage') && $this->scope->canAccessOrganization($user, $warehouse->organization_id);
    }

    public function delete(User $user, Warehouse $warehouse): bool
    {
        return $this->update($user, $warehouse);
    }

    /** Kirim/chiqim/tuzatish, rezervdan berish, boshlang‘ich qoldiq importi. */
    public function manageStock(User $user, Warehouse $warehouse): bool
    {
        return $user->can('stock.manage') && $this->scope->canAccessOrganization($user, $warehouse->organization_id);
    }
}
