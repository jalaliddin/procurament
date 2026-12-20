<?php

namespace App\Policies;

use App\Models\Department;
use App\Models\User;
use App\Services\Access\DataScope;

class DepartmentPolicy
{
    public function __construct(private readonly DataScope $scope) {}

    public function viewAny(User $user): bool
    {
        return $user->can('departments.view');
    }

    public function view(User $user, Department $department): bool
    {
        return $user->can('departments.view') && $this->scope->canAccessOrganization($user, $department->organization_id);
    }

    public function create(User $user): bool
    {
        return $user->can('departments.manage');
    }

    public function update(User $user, Department $department): bool
    {
        return $user->can('departments.manage') && $this->scope->canAccessOrganization($user, $department->organization_id);
    }

    public function delete(User $user, Department $department): bool
    {
        return $this->update($user, $department);
    }
}
