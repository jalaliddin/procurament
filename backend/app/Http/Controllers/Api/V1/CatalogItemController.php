<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\CatalogItemRequest;
use App\Http\Resources\CatalogItemResource;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Services\Audit\ActivityLogger;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CatalogItemController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('catalog.view');
        $query = CatalogItem::query()->with(['category', 'unit']);

        return CatalogItemResource::collection(ListQuery::paginate($query, $request, [
            'search' => ['name', 'code', 'description'],
            'filters' => [
                'type' => 'in',
                'is_active' => 'bool',
                'unit_id' => 'exact',
                // Kategoriya tanlansa, subkategoriyalar ham kiradi
                'category_id' => fn ($q, $v) => $q->whereIn('catalog_items.category_id', Category::withDescendantIds((int) $v)),
            ],
            'sorts' => ['name', 'code', 'type', 'created_at'],
            'default_sort' => 'name',
        ]));
    }

    public function store(CatalogItemRequest $request): CatalogItemResource
    {
        $item = CatalogItem::create($request->validated() + ['created_by' => $request->user()->id]);
        $this->logger->log('catalog_item.created', $item, ['properties' => $request->validated()]);

        return new CatalogItemResource($item->load(['category', 'unit']));
    }

    public function show(CatalogItem $catalogItem): CatalogItemResource
    {
        $this->authorize('catalog.view');

        return new CatalogItemResource($catalogItem->load(['category', 'unit']));
    }

    public function update(CatalogItemRequest $request, CatalogItem $catalogItem): CatalogItemResource
    {
        $before = $catalogItem->only(array_keys($request->validated()));
        $catalogItem->update($request->validated());
        $this->logger->log('catalog_item.updated', $catalogItem, ['properties' => ['before' => $before, 'after' => $request->validated()]]);

        return new CatalogItemResource($catalogItem->load(['category', 'unit']));
    }

    public function destroy(CatalogItem $catalogItem): JsonResponse
    {
        $this->authorize('catalog.manage');
        if ($catalogItem->stockBalances()->where('quantity', '>', 0)->exists()) {
            throw new BusinessRuleException(__('Omborda qoldig‘i bor elementni o‘chirib bo‘lmaydi. Uni nofaol qiling.'));
        }
        // Soft delete: talabnoma va so‘rovlardagi bog‘lanishlar tarixda saqlanadi
        $catalogItem->delete();
        $this->logger->log('catalog_item.deleted', $catalogItem);

        return response()->json(['message' => __('Katalog elementi o‘chirildi')]);
    }
}
