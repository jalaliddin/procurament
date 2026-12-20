<?php

namespace App\Policies;

use App\Enums\PurchaseRequestStatus;
use App\Models\Attachment;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\Access\DataScope;

class PurchaseRequestPolicy
{
    private const APPROVER_PERMISSIONS = [
        'purchase_requests.approve_department',
        'purchase_requests.review_procurement',
        'purchase_requests.approve_management',
    ];

    public function __construct(private readonly DataScope $scope) {}

    public function viewAny(User $user): bool
    {
        return $user->can('purchase_requests.view') || $user->can('procurement.view');
    }

    public function view(User $user, PurchaseRequest $request): bool
    {
        if ($user->can('purchase_requests.view') && $this->inScope($user, $request)) {
            return true;
        }

        // SSC xodimlari — o‘z SSC’siga yuborilgan so‘rovlar
        return $user->can('procurement.view')
            && ($assignment = $request->assignment()->first(['id', 'ssc_organization_id'])) !== null
            && $this->scope->canAccessOrganization($user, $assignment->ssc_organization_id);
    }

    public function create(User $user): bool
    {
        return $user->can('purchase_requests.create');
    }

    public function update(User $user, PurchaseRequest $request): bool
    {
        return $user->can('purchase_requests.create') && $this->inScope($user, $request) && $request->isEditable();
    }

    public function delete(User $user, PurchaseRequest $request): bool
    {
        return $this->update($user, $request)
            && $request->status === PurchaseRequestStatus::Draft
            && $request->submitted_at === null;
    }

    /** Ombordan rezerv qilish / bekor qilish (so‘rov tahrirlanadigan holatda). */
    public function reserve(User $user, PurchaseRequest $request): bool
    {
        return $user->can('stock.reserve') && $this->update($user, $request);
    }

    public function stockCheck(User $user, PurchaseRequest $request): bool
    {
        return ($user->can('stock.lookup') || $user->can('stock.reserve')) && $this->view($user, $request);
    }

    public function attachFiles(User $user, PurchaseRequest $request): bool
    {
        if (! $this->view($user, $request) || in_array($request->status->value, PurchaseRequestStatus::finals(), true)) {
            return false;
        }

        return $user->can('purchase_requests.create')
            || $user->can('procurement.manage')
            || collect(self::APPROVER_PERMISSIONS)->contains(fn ($p) => $user->can($p));
    }

    public function comment(User $user, PurchaseRequest $request): bool
    {
        return $this->view($user, $request);
    }

    public function deleteAttachment(User $user, PurchaseRequest $request, Attachment $attachment): bool
    {
        return $attachment->uploaded_by === $user->id && $request->isEditable() && $this->view($user, $request);
    }

    private function inScope(User $user, PurchaseRequest $request): bool
    {
        return $request->requester_id === $user->id
            || $this->scope->canAccessDepartment($user, $request->organization_id, $request->department_id);
    }
}
