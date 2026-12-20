<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AnnualPlanStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnnualPlan\AnnualPlanRequest;
use App\Http\Requests\Workflow\TransitionRequest;
use App\Http\Resources\AnnualPlanResource;
use App\Http\Resources\AnnualPlanVersionResource;
use App\Models\AnnualPlan;
use App\Services\Audit\ActivityLogger;
use App\Services\Export\AnnualPlanExport;
use App\Services\Import\AnnualPlanItemsImporter;
use App\Services\Planning\AnnualPlanService;
use App\Services\Workflow\WorkflowService;
use App\Support\Excel\PlanForm;
use App\Support\Excel\Xlsx;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnnualPlanController extends Controller
{
    public function __construct(
        private readonly AnnualPlanService $plans,
        private readonly WorkflowService $workflow,
        private readonly ActivityLogger $logger,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', AnnualPlan::class);
        $query = AnnualPlan::query()->visibleTo($request->user())
            ->with(['organization:id,name', 'department:id,name', 'creator:id,name'])
            ->withCount('items');

        return AnnualPlanResource::collection(ListQuery::paginate($query, $request, [
            'search' => ['title', 'department.name'],
            'filters' => [
                'year' => 'exact',
                'status' => 'in',
                'organization_id' => 'exact',
                'department_id' => 'exact',
                // So‘rov yaratish uchun: kamida bir marta tasdiqlangan va yopilmagan
                'usable' => fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOL) ? $q->where('version', '>', 0)->where('status', '!=', AnnualPlanStatus::Closed->value) : $q,
            ],
            'sorts' => ['year', 'title', 'status', 'total_amount', 'created_at', 'updated_at'],
            'default_sort' => '-year',
        ]));
    }

    public function store(AnnualPlanRequest $request): AnnualPlanResource
    {
        $plan = $this->plans->create($request->user(), $request->validated());

        return $this->detail($plan, $request);
    }

    public function show(Request $request, AnnualPlan $annualPlan): AnnualPlanResource
    {
        $this->authorize('view', $annualPlan);

        return $this->detail($annualPlan, $request);
    }

    public function update(AnnualPlanRequest $request, AnnualPlan $annualPlan): AnnualPlanResource
    {
        $before = $annualPlan->title;
        $annualPlan->update(['title' => $request->validated('title')]);
        $this->logger->log('annual_plan.updated', $annualPlan, ['properties' => ['before' => ['title' => $before], 'after' => ['title' => $annualPlan->title]]]);

        return $this->detail($annualPlan, $request);
    }

    public function destroy(AnnualPlan $annualPlan): JsonResponse
    {
        $this->authorize('delete', $annualPlan);
        DB::transaction(function () use ($annualPlan) {
            $this->logger->log('annual_plan.deleted', $annualPlan, ['properties' => ['title' => $annualPlan->title, 'year' => $annualPlan->year]]);
            $annualPlan->items()->delete();
            $annualPlan->forceDelete();
        });

        return response()->json(['message' => __('Talabnoma o‘chirildi')]);
    }

    public function transition(TransitionRequest $request, AnnualPlan $annualPlan, string $action): AnnualPlanResource
    {
        $this->authorize('view', $annualPlan);
        $plan = $this->workflow->transition($annualPlan, $action, $request->user(), $request->workflowInput());

        return $this->detail($plan, $request);
    }

    public function versions(AnnualPlan $annualPlan): AnonymousResourceCollection
    {
        $this->authorize('view', $annualPlan);

        return AnnualPlanVersionResource::collection($annualPlan->versions()->with('approver:id,name')->get());
    }

    public function version(AnnualPlan $annualPlan, int $version): AnnualPlanVersionResource
    {
        $this->authorize('view', $annualPlan);

        return new AnnualPlanVersionResource($annualPlan->versions()->with('approver:id,name')->where('version', $version)->firstOrFail());
    }

    /** ?variant=mtr (TMB, standart) yoki services (ish va xizmatlar) — bo‘limlar shaklida */
    public function export(Request $request, AnnualPlan $annualPlan, AnnualPlanExport $export): StreamedResponse
    {
        $this->authorize('view', $annualPlan);
        $variant = $request->validate(['variant' => ['nullable', Rule::in(PlanForm::VARIANTS)]])['variant'] ?? PlanForm::MTR;

        return $export->download($annualPlan, $variant);
    }

    /** ?variant=mtr (TMB, standart) yoki services (ish va xizmatlar) */
    public function importTemplate(Request $request, AnnualPlanItemsImporter $importer): StreamedResponse
    {
        $this->authorize('create', AnnualPlan::class);
        $variant = $request->validate(['variant' => ['nullable', Rule::in(PlanForm::VARIANTS)]])['variant'] ?? PlanForm::MTR;

        return Xlsx::download($importer->templateFor($variant), $variant === PlanForm::SERVICES ? 'talabnoma-xizmatlar-shablon.xlsx' : 'talabnoma-mtr-shablon.xlsx');
    }

    private function detail(AnnualPlan $plan, Request $request): AnnualPlanResource
    {
        $plan->load(['organization:id,name', 'department:id,name', 'creator:id,name', 'approver:id,name'])->loadCount('items');
        $user = $request->user();

        return (new AnnualPlanResource($plan))->withExtra([
            'available_actions' => $this->workflow->availableActions($plan, $user),
            'can' => [
                'update' => $user->can('update', $plan),
                'delete' => $user->can('delete', $plan),
                'attach' => $user->can('attachFiles', $plan),
                'comment' => $user->can('comment', $plan),
            ],
        ]);
    }
}
