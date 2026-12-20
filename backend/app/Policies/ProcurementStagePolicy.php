<?php

namespace App\Policies;

use App\Models\Attachment;
use App\Models\ProcurementStage;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Bosqich huquqlari topshiriqnikidan olinadi. */
class ProcurementStagePolicy
{
    public function view(User $user, ProcurementStage $stage): bool
    {
        return Gate::forUser($user)->allows('view', $stage->assignment);
    }

    public function update(User $user, ProcurementStage $stage): bool
    {
        return Gate::forUser($user)->allows('manage', $stage->assignment);
    }

    public function attachFiles(User $user, ProcurementStage $stage): bool
    {
        return Gate::forUser($user)->allows('attachFiles', $stage->assignment);
    }

    public function comment(User $user, ProcurementStage $stage): bool
    {
        return $this->view($user, $stage);
    }

    public function deleteAttachment(User $user, ProcurementStage $stage, Attachment $attachment): bool
    {
        return $attachment->uploaded_by === $user->id && $this->attachFiles($user, $stage);
    }
}
