<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\UnitRequest;
use App\Http\Resources\UnitResource;
use App\Models\AnnualPlanItem;
use App\Models\CatalogItem;
use App\Models\Unit;
use App\Services\Audit\ActivityLogger;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UnitController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('catalog.view');

        return UnitResource::collection(ListQuery::paginate(Unit::query(), $request, [
            'search' => ['name', 'short_name', 'code'],
            'filters' => ['is_active' => 'bool'],
            'sorts' => ['name', 'code'],
            'default_sort' => 'name',
        ]));
    }

    public function store(UnitRequest $request): UnitResource
    {
        $unit = Unit::create($request->validated());
        $this->logger->log('unit.created', $unit, ['properties' => $request->validated()]);

        return new UnitResource($unit);
    }

    public function show(Unit $unit): UnitResource
    {
        $this->authorize('catalog.view');

        return new UnitResource($unit);
    }

    public function update(UnitRequest $request, Unit $unit): UnitResource
    {
        $unit->update($request->validated());
        $this->logger->log('unit.updated', $unit, ['properties' => $request->validated()]);

        return new UnitResource($unit);
    }

    public function destroy(Unit $unit): JsonResponse
    {
        $this->authorize('catalog.manage');
        if (CatalogItem::withTrashed()->where('unit_id', $unit->id)->exists() || AnnualPlanItem::where('unit_id', $unit->id)->exists()) {
            throw new BusinessRuleException(__('O‘lchov birligi ishlatilmoqda. Uni nofaol qilishingiz mumkin.'));
        }
        $unit->delete();
        $this->logger->log('unit.deleted', $unit);

        return response()->json(['message' => __('O‘lchov birligi o‘chirildi')]);
    }
}
