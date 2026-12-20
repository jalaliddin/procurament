<?php

namespace App\Services\Planning;

use App\Exceptions\BusinessRuleException;
use App\Models\AnnualPlan;
use App\Models\AnnualPlanItem;
use App\Models\User;
use App\Models\WorkflowTransition;
use App\Services\Access\DataScope;
use App\Services\Workflow\AbstractWorkflowHandler;
use Illuminate\Database\Eloquent\Model;

class AnnualPlanWorkflow extends AbstractWorkflowHandler
{
    public function __construct(
        private readonly DataScope $scope,
        private readonly AnnualPlanService $plans,
    ) {}

    public function entity(): string
    {
        return 'annual_plan';
    }

    /** @param AnnualPlan $subject */
    public function authorize(User $user, Model $subject, WorkflowTransition $transition): bool
    {
        if ($this->scope->canAccessDepartment($user, $subject->organization_id, $subject->department_id)) {
            return true;
        }

        // Yaratuvchi o‘z talabnomasini (masalan, boshqa bo‘limga o‘tgan bo‘lsa ham) yubora oladi
        return $transition->action === 'submit' && $subject->created_by === $user->id;
    }

    /** @param AnnualPlan $subject */
    public function validate(Model $subject, WorkflowTransition $transition, User $user, array $input): void
    {
        if ($transition->action === 'submit' && ! AnnualPlanItem::query()->where('annual_plan_id', $subject->id)->exists()) {
            throw new BusinessRuleException(__('Talabnomada kamida bitta band bo‘lishi kerak.'), [], 'empty_plan');
        }
    }

    /** @param AnnualPlan $subject */
    public function apply(Model $subject, WorkflowTransition $transition, User $user, array $input): void
    {
        match ($transition->action) {
            'submit' => $subject->submitted_at = now(),
            'approve' => $this->plans->approve($subject, $user),
            default => null,
        };
    }

    public function approvalStage(Model $subject, WorkflowTransition $transition): ?string
    {
        return in_array($transition->action, ['approve', 'return'], true) ? 'department_head' : null;
    }
}
