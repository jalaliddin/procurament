<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Warehouse\StockMovementRequest;
use App\Http\Resources\StockBalanceResource;
use App\Http\Resources\StockMovementResource;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Access\DataScope;
use App\Services\Export\StockExport;
use App\Services\Stock\StockService;
use App\Support\ListQuery;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Qoldiqlar, harakatlar jurnali va qo‘lda kirim/chiqim/tuzatish. */
class StockController extends Controller
{
    public function __construct(
        private readonly StockService $stock,
        private readonly DataScope $scope,
    ) {}

    public function balances(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('stock.view'), 403);

        return StockBalanceResource::collection(ListQuery::paginate($this->balancesQuery($request), $request, $this->balanceConfig()));
    }

    public function exportBalances(Request $request, StockExport $export): StreamedResponse
    {
        abort_unless($request->user()->can('stock.view'), 403);
        $query = ListQuery::apply($this->balancesQuery($request), $request, $this->balanceConfig());

        return $export->balances($query);
    }

    public function movements(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('stock.view'), 403);

        return StockMovementResource::collection(ListQuery::paginate($this->movementsQuery($request), $request, $this->movementConfig()));
    }

    public function exportMovements(Request $request, StockExport $export): StreamedResponse
    {
        abort_unless($request->user()->can('stock.view'), 403);
        $query = ListQuery::apply($this->movementsQuery($request), $request, $this->movementConfig());

        return $export->movements($query);
    }

    public function store(StockMovementRequest $request): JsonResponse
    {
        $data = $request->validated();
        $warehouse = Warehouse::query()->findOrFail($data['warehouse_id']);
        $item = CatalogItem::query()->findOrFail($data['catalog_item_id']);
        $meta = ['document_number' => $data['document_number'] ?? null, 'comment' => $data['comment'] ?? null];

        $movement = match ($data['type']) {
            'receipt' => $this->stock->receipt($warehouse, $item, (string) $data['quantity'], isset($data['unit_price']) ? (string) $data['unit_price'] : null, $request->user(), $meta),
            'issue' => $this->stock->issue($warehouse, $item, (string) $data['quantity'], $request->user(), $meta),
            'adjustment' => $this->stock->adjust($warehouse, $item, (string) $data['quantity'], $data['direction'], $request->user(), $meta),
        };

        return (new StockMovementResource($movement->load(['warehouse:id,name', 'catalogItem.unit', 'user:id,name'])))->response()->setStatusCode(201);
    }

    /** Katalog elementining omborlar bo‘yicha qoldig‘i (so‘rov yaratishda moslikni tekshirish uchun). */
    public function catalogItemStock(Request $request, CatalogItem $catalogItem): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('stock.lookup') || $user->can('stock.view'), 403);

        $balances = StockBalance::query()
            ->where('catalog_item_id', $catalogItem->id)
            ->whereHas('warehouse', fn ($q) => $q->where('is_active', true))
            // stock.view egalari faqat o‘z scope’idagi omborlarni, stock.lookup egalari — barcha faol omborlarni ko‘radi
            ->when(! $user->can('stock.lookup'), fn ($q) => $q->whereHas('warehouse', fn ($w) => $w->visibleTo($user)))
            ->with('warehouse:id,name,code,organization_id')
            ->get();

        return response()->json(['data' => [
            'catalog_item' => [
                'id' => $catalogItem->id, 'code' => $catalogItem->code, 'name' => $catalogItem->name,
                'specifications_text' => $catalogItem->specificationsText(),
            ],
            'warehouses' => $balances->map(fn (StockBalance $b) => [
                'warehouse_id' => $b->warehouse_id,
                'warehouse' => $b->warehouse->name,
                'quantity' => (string) $b->quantity,
                'reserved_quantity' => (string) $b->reserved_quantity,
                'available_quantity' => $b->availableQuantity(),
            ])->values(),
            'total_available' => $balances->reduce(fn ($sum, StockBalance $b) => Money::addQty($sum, $b->availableQuantity()), '0.000'),
        ]]);
    }

    private function balancesQuery(Request $request): Builder
    {
        $query = StockBalance::query()
            ->select('stock_balances.*')
            ->join('warehouses', 'warehouses.id', '=', 'stock_balances.warehouse_id')
            ->join('catalog_items', 'catalog_items.id', '=', 'stock_balances.catalog_item_id')
            ->whereNull('warehouses.deleted_at')
            ->with(['warehouse:id,name,code', 'catalogItem.unit', 'catalogItem.category:id,name']);
        $this->scope->apply($query, $request->user(), 'warehouses.organization_id', null);

        return $query;
    }

    private function balanceConfig(): array
    {
        return [
            'search' => ['catalogItem.name', 'catalogItem.code'],
            'filters' => [
                'warehouse_id' => 'exact',
                'catalog_item_id' => 'exact',
                'category_id' => fn ($q, $v) => $q->whereIn('catalog_items.category_id', Category::withDescendantIds((int) $v)),
                'only_available' => fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOL) ? $q->whereRaw('stock_balances.quantity - stock_balances.reserved_quantity > 0') : $q,
                'hide_empty' => fn ($q, $v) => filter_var($v, FILTER_VALIDATE_BOOL) ? $q->where('stock_balances.quantity', '>', 0) : $q,
            ],
            'sorts' => ['name' => 'catalog_items.name', 'code' => 'catalog_items.code', 'warehouse' => 'warehouses.name', 'quantity', 'reserved_quantity', 'updated_at'],
            'default_sort' => 'name',
        ];
    }

    private function movementsQuery(Request $request): Builder
    {
        $query = StockMovement::query()
            ->select('stock_movements.*')
            ->join('warehouses', 'warehouses.id', '=', 'stock_movements.warehouse_id')
            ->with(['warehouse:id,name', 'catalogItem.unit', 'user:id,name']);
        $this->scope->apply($query, $request->user(), 'warehouses.organization_id', null);

        return $query;
    }

    private function movementConfig(): array
    {
        return [
            'search' => ['number', 'document_number', 'comment', 'catalogItem.name', 'catalogItem.code'],
            'filters' => [
                'warehouse_id' => 'exact',
                'catalog_item_id' => 'exact',
                'type' => 'in',
                'user_id' => 'exact',
                'date_from' => ListQuery::localDateFrom('stock_movements.created_at'),
                'date_to' => ListQuery::localDateTo('stock_movements.created_at'),
            ],
            'sorts' => ['created_at', 'number', 'quantity'],
            'default_sort' => '-id',
        ];
    }
}
