<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\AnnualPlan\AnnualPlanItemRequest;
use App\Http\Resources\AnnualPlanItemResource;
use App\Models\AnnualPlan;
use App\Models\AnnualPlanItem;
use App\Services\Planning\AnnualPlanService;
use App\Services\Planning\PlanUsageService;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AnnualPlanItemController extends Controller
{
    public function __construct(
        private readonly AnnualPlanService $plans,
        private readonly PlanUsageService $usage,
    ) {}

    public function index(Request $request, AnnualPlan $annualPlan): AnonymousResourceCollection
    {
        $this->authorize('view', $annualPlan);
        $query = AnnualPlanItem::query()->where('annual_plan_id', $annualPlan->id)
            ->with(['catalogItem:id,code,name', 'category:id,name', 'unit:id,name,short_name']);

        $page = ListQuery::paginate($query, $request, [
            'search' => ['name', 'specifications', 'justification', 'catalogItem.code'],
            'filters' => [
                'type' => 'in', 'status' => 'in', 'expected_month' => 'exact', 'category_id' => 'exact',
                // Xarid so‘rovi uchun: faqat tasdiqlangan limitli bandlar
                'approved' => fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOL) ? $q->whereNotNull('approved_quantity') : $q,
            ],
            'sorts' => ['line_no', 'name', 'quantity', 'unit_price', 'total_amount', 'expected_month'],
            'default_sort' => 'line_no',
        ]);

        $usage = $this->usage->usage($page->getCollection()->pluck('id')->all());
        $page->setCollection($page->getCollection()->map(fn (AnnualPlanItem $item) => (new AnnualPlanItemResource($item))->withUsage($usage[$item->id])));

        return AnnualPlanItemResource::collection($page);
    }

    public function store(AnnualPlanItemRequest $request, AnnualPlan $annualPlan): AnnualPlanItemResource
    {
        $item = $this->plans->addItem($annualPlan, $request->validated(), $request->user());

        return $this->resource($item);
    }

    public function update(AnnualPlanItemRequest $request, AnnualPlan $annualPlan, AnnualPlanItem $item): AnnualPlanItemResource
    {
        $item = $this->plans->updateItem($item, $request->validated(), $request->user());

        return $this->resource($item);
    }

    public function destroy(Request $request, AnnualPlan $annualPlan, AnnualPlanItem $item): JsonResponse
    {
        $this->authorize('update', $annualPlan);
        $this->plans->deleteItem($item, $request->user());

        return response()->json(['message' => __('Band o‘chirildi')]);
    }

    private function resource(AnnualPlanItem $item): AnnualPlanItemResource
    {
        $item->load(['catalogItem:id,code,name', 'category:id,name', 'unit:id,name,short_name']);

        return (new AnnualPlanItemResource($item))->withUsage($this->usage->forItem($item));
    }
}
