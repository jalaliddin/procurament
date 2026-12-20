<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AssignmentStatus;
use App\Http\Controllers\Controller;
use App\Models\ProcurementAssignment;
use App\Models\RequestStatus;
use App\Services\Access\DataScope;
use App\Services\Approvals\ApprovalInboxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ApprovalController extends Controller
{
    private const LIMIT = 500;

    public function __construct(
        private readonly ApprovalInboxService $inbox,
        private readonly DataScope $scope,
    ) {}

    /** Kelishuv inbox: navbatdagi xarid so‘rovlari va yillik talabnomalar (eng eskisi birinchi). */
    public function inbox(Request $request): JsonResponse
    {
        $user = $request->user();
        $statuses = RequestStatus::map();
        $rows = collect();

        if ($query = $this->inbox->requests($user)) {
            $query->with(['organization:id,name', 'department:id,name', 'requester:id,name'])
                ->orderBy('submitted_at')->orderBy('id')->limit(self::LIMIT)->get()
                ->each(fn ($pr) => $rows->push([
                    'type' => 'purchase_request',
                    'type_label' => 'Xarid so‘rovi',
                    'id' => $pr->id,
                    'number' => $pr->number,
                    'title' => $pr->title,
                    'status' => $pr->status->value,
                    'status_label' => $statuses[$pr->status->value]['name'] ?? $pr->status->value,
                    'status_color' => $statuses[$pr->status->value]['color'] ?? 'gray',
                    'organization' => $pr->organization?->name,
                    'department' => $pr->department?->name,
                    'author' => $pr->requester?->name,
                    'amount' => (string) $pr->total_amount,
                    'currency' => $pr->currency,
                    'exceeds_limit' => $pr->exceeds_limit,
                    'submitted_at' => $pr->submitted_at?->toIso8601ZuluString(),
                    'waiting_since' => $pr->updated_at?->toIso8601ZuluString(),
                    'url' => '/purchase-requests/'.$pr->id,
                ]));
        }

        if ($query = $this->inbox->plans($user)) {
            $query->with(['organization:id,name', 'department:id,name', 'creator:id,name'])
                ->orderBy('submitted_at')->orderBy('id')->limit(self::LIMIT)->get()
                ->each(fn ($plan) => $rows->push([
                    'type' => 'annual_plan',
                    'type_label' => 'Yillik talabnoma',
                    'id' => $plan->id,
                    'number' => $plan->year.'-yil',
                    'title' => $plan->title,
                    'status' => $plan->status->value,
                    'status_label' => $plan->status->label(),
                    'status_color' => $plan->status->color(),
                    'organization' => $plan->organization?->name,
                    'department' => $plan->department?->name,
                    'author' => $plan->creator?->name,
                    'amount' => (string) $plan->total_amount,
                    'currency' => $plan->currency,
                    'exceeds_limit' => false,
                    'submitted_at' => $plan->submitted_at?->toIso8601ZuluString(),
                    'waiting_since' => $plan->updated_at?->toIso8601ZuluString(),
                    'url' => '/annual-plans/'.$plan->id,
                ]));
        }

        $sorted = $rows->sortBy(fn ($r) => $r['submitted_at'] ?? $r['waiting_since'])->values();

        return response()->json(['data' => $sorted, 'meta' => ['total' => $sorted->count()]]);
    }

    /** Menyu nishonlari: kelishuv navbati va o‘qilmagan bildirishnomalar. */
    public function navCounts(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(['data' => [
            'inbox' => $this->inbox->count($user),
            'notifications' => $user->unreadNotifications()->count(),
            'procurement' => $this->newAssignments($request->user()),
        ]]);
    }

    /** SSC navbati: qabul qilinishi kutilayotgan topshiriqlar (faqat `procurement.accept`). */
    private function newAssignments($user): int
    {
        if (! $user->can('procurement.accept')) {
            return 0;
        }
        $orgIds = $this->scope->organizationIds($user);

        return ProcurementAssignment::query()
            ->where('status', AssignmentStatus::New->value)
            ->when($orgIds !== null, fn ($q) => $q->whereIn('ssc_organization_id', $orgIds ?: [0]))
            ->count();
    }
}
