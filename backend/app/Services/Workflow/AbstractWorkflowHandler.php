<?php

namespace App\Services\Workflow;

use App\Contracts\WorkflowHandler;
use App\Models\User;
use App\Models\WorkflowTransition;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;

abstract class AbstractWorkflowHandler implements WorkflowHandler
{
    public function currentStatus(Model $subject): string
    {
        $status = $subject->getAttribute('status');

        return $status instanceof BackedEnum ? (string) $status->value : (string) $status;
    }

    public function setStatus(Model $subject, string $status): void
    {
        $subject->setAttribute('status', $status);
    }

    public function validate(Model $subject, WorkflowTransition $transition, User $user, array $input): void {}

    public function apply(Model $subject, WorkflowTransition $transition, User $user, array $input): void {}

    public function approvalStage(Model $subject, WorkflowTransition $transition): ?string
    {
        return null;
    }

    public function followUp(Model $subject, WorkflowTransition $transition): ?string
    {
        return null;
    }

    public function context(Model $subject): Model
    {
        return $subject;
    }
}
