<?php

namespace App\Policies;

use App\Enums\AnnualPlanStatus;
use App\Models\AnnualPlan;
use App\Models\Attachment;
use App\Models\User;
use App\Services\Access\DataScope;

class AnnualPlanPolicy
{
    public function __construct(private readonly DataScope $scope) {}

    public function viewAny(User $user): bool
    {
        return $user->can('annual_plans.view');
    }

    public function view(User $user, AnnualPlan $plan): bool
    {
        return $user->can('annual_plans.view') && $this->inScope($user, $plan);
    }

    public function create(User $user): bool
    {
        return $user->can('annual_plans.create');
    }

    /** Sarlavha va bandlarni tahrirlash, import qilish. */
    public function update(User $user, AnnualPlan $plan): bool
    {
        return $user->can('annual_plans.create') && $this->inScope($user, $plan) && $plan->isEditable();
    }

    public function delete(User $user, AnnualPlan $plan): bool
    {
        return $this->update($user, $plan) && $plan->status === AnnualPlanStatus::Draft && $plan->version === 0;
    }

    public function attachFiles(User $user, AnnualPlan $plan): bool
    {
        return $this->view($user, $plan)
            && ($user->can('annual_plans.create') || $user->can('annual_plans.approve'))
            && $plan->status !== AnnualPlanStatus::Closed;
    }

    public function comment(User $user, AnnualPlan $plan): bool
    {
        return $this->view($user, $plan);
    }

    public function deleteAttachment(User $user, AnnualPlan $plan, Attachment $attachment): bool
    {
        return $attachment->uploaded_by === $user->id && $plan->isEditable() && $this->view($user, $plan);
    }

    private function inScope(User $user, AnnualPlan $plan): bool
    {
        return $plan->created_by === $user->id
            || $this->scope->canAccessDepartment($user, $plan->organization_id, $plan->department_id);
    }
}
