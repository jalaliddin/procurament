<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Warehouse\WarehouseRequest;
use App\Http\Resources\WarehouseResource;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Audit\ActivityLogger;
use App\Services\Import\StockBalancesImporter;
use App\Support\Excel\Xlsx;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WarehouseController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Warehouse::class);
        $query = Warehouse::query()->visibleTo($request->user())
            ->with(['organization:id,name', 'manager:id,name'])
            ->withCount(['balances as items_count' => fn ($q) => $q->where('quantity', '>', 0)]);

        return WarehouseResource::collection(ListQuery::paginate($query, $request, [
            'search' => ['name', 'code', 'address'],
            'filters' => ['organization_id' => 'exact', 'is_active' => 'bool'],
            'sorts' => ['name', 'code', 'created_at'],
            'default_sort' => 'name',
        ]));
    }

    public function store(WarehouseRequest $request): WarehouseResource
    {
        $warehouse = Warehouse::create($request->validated());
        $this->logger->log('warehouse.created', $warehouse, ['properties' => $request->validated()]);

        return new WarehouseResource($warehouse->load(['organization:id,name', 'manager:id,name']));
    }

    public function show(Warehouse $warehouse): WarehouseResource
    {
        $this->authorize('view', $warehouse);

        return new WarehouseResource($warehouse->load(['organization:id,name', 'manager:id,name']));
    }

    public function update(WarehouseRequest $request, Warehouse $warehouse): WarehouseResource
    {
        $before = $warehouse->only(array_keys($request->validated()));
        $warehouse->update($request->validated());
        $this->logger->log('warehouse.updated', $warehouse, ['properties' => ['before' => $before, 'after' => $request->validated()]]);

        return new WarehouseResource($warehouse->load(['organization:id,name', 'manager:id,name']));
    }

    public function destroy(Warehouse $warehouse): JsonResponse
    {
        $this->authorize('delete', $warehouse);
        if (StockBalance::query()->where('warehouse_id', $warehouse->id)->where('quantity', '>', 0)->exists()) {
            throw new BusinessRuleException(__('Omborda qoldiq bor — uni o‘chirib bo‘lmaydi. Ombor nofaol qilinishi mumkin.'));
        }
        $warehouse->delete();
        $this->logger->log('warehouse.deleted', $warehouse);

        return response()->json(['message' => __('Ombor o‘chirildi')]);
    }

    public function importTemplate(StockBalancesImporter $importer): StreamedResponse
    {
        abort_unless(request()->user()->can('stock.manage'), 403);

        return Xlsx::download($importer->template(), 'ombor-qoldiq-shablon.xlsx');
    }
}
