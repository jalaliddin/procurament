<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\StockMovementResource;
use App\Http\Resources\StockReservationResource;
use App\Models\StockReservation;
use App\Services\Access\DataScope;
use App\Services\Purchasing\PurchaseRequestService;
use App\Services\Stock\StockService;
use App\Support\ListQuery;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class StockReservationController extends Controller
{
    public function __construct(
        private readonly StockService $stock,
        private readonly DataScope $scope,
        private readonly PurchaseRequestService $requests,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        abort_unless($request->user()->can('stock.view'), 403);
        $query = StockReservation::query()
            ->select('stock_reservations.*')
            ->join('warehouses', 'warehouses.id', '=', 'stock_reservations.warehouse_id')
            ->with(['warehouse:id,name', 'catalogItem.unit', 'user:id,name', 'requestItem.request:id,number,title,status']);
        $this->scope->apply($query, $request->user(), 'warehouses.organization_id', null);

        return StockReservationResource::collection(ListQuery::paginate($query, $request, [
            'search' => ['catalogItem.name', 'catalogItem.code', 'requestItem.request.number'],
            'filters' => ['status' => 'in', 'warehouse_id' => 'exact', 'catalog_item_id' => 'exact'],
            'sorts' => ['created_at', 'quantity', 'status'],
            'default_sort' => '-id',
        ]));
    }

    /** Rezervdan amalda berish — ombor mudiri. */
    public function issue(Request $request, StockReservation $reservation): JsonResponse
    {
        $this->authorize('manageStock', $reservation->warehouse);
        $data = $request->validate([
            'quantity' => ['nullable', 'numeric', 'gt:0', 'regex:/^\d+(\.\d{1,3})?$/'],
            'document_number' => ['nullable', 'string', 'max:100'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ]);
        $movement = $this->stock->issueReserved($reservation, isset($data['quantity']) ? (string) $data['quantity'] : null, $request->user(), $data['comment'] ?? null, $data['document_number'] ?? null);

        return response()->json(['data' => (new StockMovementResource($movement->load(['warehouse:id,name', 'catalogItem.unit', 'user:id,name'])))->resolve($request)]);
    }

    /** Rezervni bekor qilish — ombor mudiri yoki so‘rov egasi (so‘rov qoralama/qaytarilgan holatida). */
    public function release(Request $request, StockReservation $reservation): JsonResponse
    {
        $user = $request->user();
        $purchaseRequest = $reservation->requestItem?->request;
        $allowed = $user->can('manageStock', $reservation->warehouse)
            || ($purchaseRequest && $user->can('reserve', $purchaseRequest));
        if (! $allowed) {
            throw new AuthorizationException;
        }
        $data = $request->validate(['comment' => ['required', 'string', 'max:2000']]);

        $this->requests->releaseReservation($reservation, $user, $data['comment']);

        return response()->json(['message' => __('Rezerv bekor qilindi'), 'data' => (new StockReservationResource($reservation->fresh(['warehouse:id,name', 'catalogItem.unit', 'user:id,name'])))->resolve($request)]);
    }
}
