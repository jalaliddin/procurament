<?php

namespace App\Services\Approvals;

use App\Enums\AnnualPlanStatus;
use App\Models\AnnualPlan;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\Access\DataScope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Foydalanuvchi navbatidagi hujjatlar. Qoidalar workflow handler’lari bilan bir xil:
 * bo‘lim boshlig‘i bosqichi — bo‘lim doirasi, keyingi bosqichlar — tashkilot doirasi.
 */
class ApprovalInboxService
{
    /** status => kerakli permission */
    public const REQUEST_STATUSES = [
        'submitted_to_head' => 'purchase_requests.approve_department',
        'procurement_review' => 'purchase_requests.review_procurement',
        'procurement_agreed' => 'purchase_requests.review_procurement',
        'management_review' => 'purchase_requests.approve_management',
    ];

    public function __construct(private readonly DataScope $scope) {}

    public function requests(User $user): ?Builder
    {
        $statuses = array_keys(array_filter(self::REQUEST_STATUSES, fn (string $permission) => $user->can($permission)));
        if ($statuses === []) {
            return null;
        }
        $orgIds = $this->scope->organizationIds($user);
        $dept = $this->scope->departmentRestriction($user);

        return PurchaseRequest::query()->where(function (Builder $q) use ($statuses, $orgIds, $dept) {
            foreach ($statuses as $status) {
                $q->orWhere(function (Builder $s) use ($status, $orgIds, $dept) {
                    $s->where('purchase_requests.status', $status);
                    if ($orgIds !== null) {
                        $s->whereIn('purchase_requests.organization_id', $orgIds ?: [0]);
                    }
                    if ($status === 'submitted_to_head' && $dept !== null) {
                        $s->where('purchase_requests.department_id', $dept);
                    }
                });
            }
        });
    }

    public function plans(User $user): ?Builder
    {
        if (! $user->can('annual_plans.approve')) {
            return null;
        }
        $query = AnnualPlan::query()->where('annual_plans.status', AnnualPlanStatus::Submitted->value);

        return $this->scope->apply($query, $user, 'annual_plans.organization_id', 'annual_plans.department_id');
    }

    public function count(User $user): int
    {
        return ($this->requests($user)?->count() ?? 0) + ($this->plans($user)?->count() ?? 0);
    }
}
