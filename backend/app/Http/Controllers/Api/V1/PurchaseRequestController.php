<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseRequest\CheckLimitsRequest;
use App\Http\Requests\PurchaseRequest\PurchaseRequestRequest;
use App\Http\Requests\PurchaseRequest\SendToSscRequest;
use App\Http\Requests\Workflow\TransitionRequest;
use App\Http\Resources\PurchaseRequestResource;
use App\Models\AnnualPlanItem;
use App\Models\PurchaseRequest;
use App\Services\Approvals\ApprovalInboxService;
use App\Services\Procurement\AssignmentLetterService;
use App\Services\Purchasing\EdoLetterService;
use App\Services\Purchasing\LimitService;
use App\Services\Purchasing\PurchaseRequestService;
use App\Services\Workflow\WorkflowService;
use App\Support\ListQuery;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PurchaseRequestController extends Controller
{
    public function __construct(
        private readonly PurchaseRequestService $requests,
        private readonly WorkflowService $workflow,
        private readonly LimitService $limits,
        private readonly ApprovalInboxService $inbox,
        private readonly AssignmentLetterService $letters,
        private readonly EdoLetterService $edoLetters,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', PurchaseRequest::class);
        $user = $request->user();
        $query = PurchaseRequest::query()->visibleTo($user)
            ->with(['organization:id,name', 'department:id,name', 'requester:id,name', 'assignment:id,purchase_request_id,number,status,due_date,letter_date'])
            ->withCount('items');

        return PurchaseRequestResource::collection(ListQuery::paginate($query, $request, [
            'search' => ['number', 'title', 'requester.name', 'department.name'],
            'filters' => [
                'status' => 'in',
                'organization_id' => 'exact',
                'department_id' => 'exact',
                'requester_id' => 'exact',
                'annual_plan_id' => 'exact',
                'exceeds_limit' => fn ($q, $v) => $q->where('exceeds_limit', filter_var($v, FILTER_VALIDATE_BOOL)),
                'year' => fn ($q, $v) => $q->whereHas('annualPlan', fn ($p) => $p->where('year', (int) $v)),
                'mine' => fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOL) ? $q->where('requester_id', $user->id) : $q,
                'active' => fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOL) ? $q->whereNotIn('status', ['rejected', 'completed', 'cancelled']) : $q,
                'inbox' => function ($q, $v) use ($user) {
                    if (! filter_var($v, FILTER_VALIDATE_BOOL)) {
                        return $q;
                    }
                    $inbox = $this->inbox->requests($user);

                    return $inbox ? $q->whereIn('purchase_requests.id', $inbox->select('purchase_requests.id')) : $q->whereRaw('1 = 0');
                },
                'overdue' => fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOL)
                    ? $q->whereHas('assignment', fn ($a) => $a->whereNotIn('status', ['completed', 'cancelled'])->where('due_date', '<', now('Asia/Tashkent')->toDateString()))
                    : $q,
                'date_from' => ListQuery::localDateFrom('purchase_requests.created_at'),
                'date_to' => ListQuery::localDateTo('purchase_requests.created_at'),
            ],
            'sorts' => ['number', 'title', 'request_date', 'status', 'total_amount', 'needed_by', 'submitted_at', 'created_at', 'updated_at'],
            'default_sort' => '-id',
        ]));
    }

    public function store(PurchaseRequestRequest $request): PurchaseRequestResource
    {
        $pr = $this->requests->create($request->user(), $request->validated());

        return $this->detail($pr, $request);
    }

    public function show(Request $request, PurchaseRequest $purchaseRequest): PurchaseRequestResource
    {
        $this->authorize('view', $purchaseRequest);

        return $this->detail($purchaseRequest, $request);
    }

    public function update(PurchaseRequestRequest $request, PurchaseRequest $purchaseRequest): PurchaseRequestResource
    {
        $pr = $this->requests->update($purchaseRequest, $request->user(), $request->validated());

        return $this->detail($pr, $request);
    }

    public function destroy(Request $request, PurchaseRequest $purchaseRequest): JsonResponse
    {
        $this->authorize('delete', $purchaseRequest);
        $this->requests->delete($purchaseRequest, $request->user());

        return response()->json(['message' => __('So‘rov o‘chirildi')]);
    }

    public function transition(TransitionRequest $request, PurchaseRequest $purchaseRequest, string $action): PurchaseRequestResource
    {
        $this->authorize('view', $purchaseRequest);
        $pr = $this->workflow->transition($purchaseRequest, $action, $request->user(), $request->workflowInput());

        return $this->detail($pr, $request);
    }

    /** Bo‘lim boshlig‘i EDO xati fayllari, raqami va sanasi bilan kelishilgan so‘rovni SSCga yuboradi. */
    public function sendToSsc(SendToSscRequest $request, PurchaseRequest $purchaseRequest): PurchaseRequestResource
    {
        $this->authorize('view', $purchaseRequest);
        $pr = $this->workflow->transition($purchaseRequest, 'send_to_ssc', $request->user(), $request->workflowInput());

        return $this->detail($pr, $request);
    }

    /** Forma ichida — saqlashdan oldin limitni ko‘rsatish (bloklamasdan). */
    public function checkLimits(CheckLimitsRequest $request): JsonResponse
    {
        $data = $request->validated();
        $planItems = AnnualPlanItem::query()->where('annual_plan_id', $data['annual_plan_id'])
            ->whereIn('id', collect($data['items'])->pluck('annual_plan_item_id'))
            ->get(['id', 'approved_unit_price', 'unit_price'])->keyBy('id');

        $lines = collect($data['items'])
            ->filter(fn ($row) => $planItems->has((int) $row['annual_plan_item_id']))
            ->map(function ($row) use ($planItems) {
                $planItem = $planItems[(int) $row['annual_plan_item_id']];
                $price = isset($row['unit_price']) && $row['unit_price'] !== '' && $row['unit_price'] !== null
                    ? (string) $row['unit_price'] : (string) ($planItem->approved_unit_price ?? $planItem->unit_price);
                $qty = Money::normalize((string) $row['quantity'], Money::QUANTITY_SCALE);

                return ['annual_plan_item_id' => $planItem->id, 'quantity' => $qty, 'total_amount' => Money::multiply($qty, Money::normalize($price))];
            });

        $result = $this->limits->check($lines, $data['purchase_request_id'] ?? null);

        return response()->json(['data' => ['exceeds' => $result['exceeds'], 'items' => array_values($result['items'])]]);
    }

    private function detail(PurchaseRequest $pr, Request $request): PurchaseRequestResource
    {
        $pr->load([
            'organization:id,name', 'department:id,name', 'requester:id,name', 'annualPlan:id,title,year,version',
            'items.unit', 'items.catalogItem', 'items.planItem',
            'items.reservations' => fn ($q) => $q->with(['warehouse:id,name', 'catalogItem.unit', 'user:id,name'])->orderBy('id'),
            'approvals.user:id,name,position',
            'assignment.sscOrganization:id,name', 'assignment.responsible:id,name',
        ])->loadCount('items');
        $user = $request->user();
        $limits = $this->requests->limitsFor($pr);
        $letter = $pr->assignment ? $this->letters->current($pr->assignment) : null;

        return (new PurchaseRequestResource($pr))->withExtra([
            'limits' => ['exceeds' => $limits['exceeds'], 'items' => array_values($limits['items'])],
            'letter' => $letter && $user->can('view', $pr->assignment) ? [
                'id' => $letter->id,
                'title' => $letter->title,
                'version' => $letter->version,
                'created_at' => $letter->created_at?->toIso8601ZuluString(),
                'download_url' => '/attachments/'.$letter->id.'/download',
            ] : null,
            'edo_letter' => $this->edoLetters->payload($pr, $pr->assignment),
            'available_actions' => $this->workflow->availableActions($pr, $user),
            'can' => [
                'update' => $user->can('update', $pr),
                'delete' => $user->can('delete', $pr),
                'reserve' => $user->can('reserve', $pr),
                'stock_check' => $user->can('stockCheck', $pr),
                'attach' => $user->can('attachFiles', $pr),
                'comment' => $user->can('comment', $pr),
                'exceed_limit' => $user->can('purchase_requests.exceed_limit'),
            ],
        ]);
    }
}
