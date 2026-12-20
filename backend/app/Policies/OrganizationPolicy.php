<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;
use App\Services\Access\DataScope;

class OrganizationPolicy
{
    public function __construct(private readonly DataScope $scope) {}

    public function viewAny(User $user): bool
    {
        return $user->can('organizations.view');
    }

    public function view(User $user, Organization $organization): bool
    {
        return $user->can('organizations.view') && $this->scope->canAccessOrganization($user, $organization->id);
    }

    public function create(User $user): bool
    {
        return $user->can('organizations.manage');
    }

    public function update(User $user, Organization $organization): bool
    {
        return $user->can('organizations.manage') && $this->scope->canAccessOrganization($user, $organization->id);
    }

    public function delete(User $user, Organization $organization): bool
    {
        return $this->update($user, $organization);
    }
}
