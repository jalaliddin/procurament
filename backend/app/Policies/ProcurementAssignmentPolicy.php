<?php

namespace App\Policies;

use App\Enums\AssignmentStatus;
use App\Models\Attachment;
use App\Models\ProcurementAssignment;
use App\Models\User;
use App\Services\Access\DataScope;
use Illuminate\Support\Facades\Gate;

class ProcurementAssignmentPolicy
{
    public function __construct(private readonly DataScope $scope) {}

    public function viewAny(User $user): bool
    {
        return $user->can('procurement.view');
    }

    /** SSC doirasidagi xodim yoki so‘rovni ko‘ra oladigan foydalanuvchi. */
    public function view(User $user, ProcurementAssignment $assignment): bool
    {
        if ($user->can('procurement.view') && $this->scope->canAccessOrganization($user, $assignment->ssc_organization_id)) {
            return true;
        }

        return Gate::forUser($user)->allows('view', $assignment->request);
    }

    /** Qabul qilish va mas’ulni almashtirish (holat servisda tekshiriladi — parallel amalda 409). */
    public function accept(User $user, ProcurementAssignment $assignment): bool
    {
        return $user->can('procurement.accept') && $this->scope->canAccessOrganization($user, $assignment->ssc_organization_id);
    }

    /** Bosqichlarni yuritish va xaridni yakunlash. */
    public function manage(User $user, ProcurementAssignment $assignment): bool
    {
        return $user->can('procurement.manage') && $this->scope->canAccessOrganization($user, $assignment->ssc_organization_id);
    }

    /** Xat korxona nomidan: rekvizitlar o‘zgarganda xaridlar bo‘limi yoki administrator qayta yaratadi. */
    public function regenerateLetter(User $user, ProcurementAssignment $assignment): bool
    {
        if ($user->can('settings.manage')) {
            return true;
        }

        return $user->can('purchase_requests.review_procurement')
            && $this->scope->canAccessOrganization($user, $assignment->request?->organization_id);
    }

    public function attachFiles(User $user, ProcurementAssignment $assignment): bool
    {
        return $this->manage($user, $assignment)
            && ! in_array($assignment->status, [AssignmentStatus::Completed, AssignmentStatus::Cancelled], true);
    }

    public function comment(User $user, ProcurementAssignment $assignment): bool
    {
        return $this->view($user, $assignment);
    }

    public function deleteAttachment(User $user, ProcurementAssignment $assignment, Attachment $attachment): bool
    {
        return $attachment->uploaded_by === $user->id
            && $attachment->document_type !== 'assignment_letter'
            && $this->attachFiles($user, $assignment);
    }
}
