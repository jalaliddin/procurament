<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseRequest\ReserveRequest;
use App\Http\Resources\StockReservationResource;
use App\Models\CatalogItem;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\Warehouse;
use App\Services\Purchasing\PurchaseRequestService;
use App\Services\Stock\SimilarStockFinder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** So‘rov bandi bo‘yicha ombor tekshiruvi va rezerv. */
class PurchaseRequestStockController extends Controller
{
    public function __construct(private readonly PurchaseRequestService $requests) {}

    public function check(Request $request, PurchaseRequest $purchaseRequest, PurchaseRequestItem $item): JsonResponse
    {
        $this->authorize('stockCheck', $purchaseRequest);
        $item->setRelation('request', $purchaseRequest);

        return response()->json(['data' => $this->requests->stockCheck($item)]);
    }

    public function similar(Request $request, PurchaseRequest $purchaseRequest, PurchaseRequestItem $item, SimilarStockFinder $finder): JsonResponse
    {
        $this->authorize('stockCheck', $purchaseRequest);
        $request->validate(['q' => ['nullable', 'string', 'max:255']]);

        $query = trim((string) $request->query('q', ''));
        if ($query === '') {
            $query = $finder->defaultQuery($item);
        }

        return response()->json(['data' => [
            'query' => $query,
            'results' => $finder->find($query, $item->catalog_item_id, $item->unit_id),
        ]]);
    }

    public function reserve(ReserveRequest $request, PurchaseRequest $purchaseRequest, PurchaseRequestItem $item): JsonResponse
    {
        $data = $request->validated();
        $warehouse = Warehouse::query()->findOrFail($data['warehouse_id']);
        $item->setRelation('request', $purchaseRequest);

        $reservation = $this->requests->reserve($item, $warehouse, (string) $data['quantity'], (bool) $data['match_confirmed'], $request->user(), isset($data['catalog_item_id']) ? CatalogItem::query()->findOrFail($data['catalog_item_id']) : null);

        return response()->json([
            'message' => __('Ombordan band qilindi'),
            'data' => (new StockReservationResource($reservation->load(['warehouse:id,name', 'catalogItem.unit', 'user:id,name'])))->resolve($request),
        ], 201);
    }
}
