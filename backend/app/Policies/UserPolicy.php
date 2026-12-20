<?php

namespace App\Policies;

use App\Models\User;
use App\Services\Access\DataScope;

class UserPolicy
{
    public function __construct(private readonly DataScope $scope) {}

    public function viewAny(User $actor): bool
    {
        return $actor->can('users.view');
    }

    public function view(User $actor, User $user): bool
    {
        return $actor->can('users.view') && $this->scope->canAccessOrganization($actor, $user->organization_id);
    }

    public function create(User $actor): bool
    {
        return $actor->can('users.manage');
    }

    public function update(User $actor, User $user): bool
    {
        return $actor->can('users.manage') && $this->scope->canAccessOrganization($actor, $user->organization_id);
    }

    public function delete(User $actor, User $user): bool
    {
        return $actor->id !== $user->id && $this->update($actor, $user);
    }
}
