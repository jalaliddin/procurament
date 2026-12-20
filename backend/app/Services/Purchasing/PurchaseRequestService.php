<?php

namespace App\Services\Purchasing;

use App\Enums\PurchaseRequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AnnualPlan;
use App\Models\AnnualPlanItem;
use App\Models\CatalogItem;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\StockBalance;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\ActivityLogger;
use App\Services\DocumentNumberService;
use App\Services\Stock\StockService;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Xarid so‘rovi: yaratish, bandlarni sinxronlash, summalar, limit bayroqlari,
 * ombor tekshiruvi va rezervlar (so‘rov bandidagi reserved_quantity bilan sinxron).
 */
class PurchaseRequestService
{
    public function __construct(
        private readonly DocumentNumberService $numbers,
        private readonly LimitService $limits,
        private readonly StockService $stock,
        private readonly ActivityLogger $logger,
    ) {}

    /** @param array{annual_plan_id: int, title: string, justification: string, needed_by?: ?string, items: array<int, array<string, mixed>>} $data */
    public function create(User $user, array $data): PurchaseRequest
    {
        return DB::transaction(function () use ($user, $data) {
            $plan = AnnualPlan::query()->findOrFail($data['annual_plan_id']);
            $this->assertPlanUsable($plan);

            $request = PurchaseRequest::create([
                'number' => $this->numbers->next('PR'),
                'request_date' => now('Asia/Tashkent')->toDateString(),
                'organization_id' => $plan->organization_id,
                'department_id' => $plan->department_id,
                'requester_id' => $user->id,
                'annual_plan_id' => $plan->id,
                'title' => $data['title'],
                'justification' => $data['justification'],
                'needed_by' => $data['needed_by'] ?? null,
                'status' => PurchaseRequestStatus::Draft->value,
                'currency' => $plan->currency,
            ]);
            $this->syncItems($request, $data['items']);
            $this->recalculate($request);

            $this->logger->log('purchase_request.created', $request, [
                'causer' => $user,
                'properties' => ['number' => $request->number, 'total_amount' => (string) $request->total_amount],
            ]);

            return $request;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(PurchaseRequest $request, User $user, array $data): PurchaseRequest
    {
        return DB::transaction(function () use ($request, $user, $data) {
            $request = $this->lockEditable($request);
            $before = $request->only(['title', 'justification', 'needed_by', 'total_amount']);

            $request->fill(array_intersect_key($data, array_flip(['title', 'justification', 'needed_by'])));
            $request->save();
            if (array_key_exists('items', $data)) {
                $this->syncItems($request, $data['items']);
            }
            $this->recalculate($request);

            $this->logger->log('purchase_request.updated', $request, [
                'causer' => $user,
                'properties' => [
                    'before' => array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : (string) $v, $before),
                    'after' => ['title' => $request->title, 'total_amount' => (string) $request->total_amount],
                ],
            ]);

            return $request;
        });
    }

    /** Faqat hech qachon yuborilmagan qoralama o‘chiriladi (soft delete); faol rezervlar bo‘shatiladi. */
    public function delete(PurchaseRequest $request, User $user): void
    {
        DB::transaction(function () use ($request, $user) {
            $request = $this->lockEditable($request);
            if ($request->status !== PurchaseRequestStatus::Draft || $request->submitted_at !== null) {
                throw new BusinessRuleException(__('Faqat hali yuborilmagan qoralamani o‘chirish mumkin. Boshqa holatda so‘rovni bekor qiling.'), [], 'not_deletable');
            }
            $this->releaseAll($request, $user, __('So‘rov o‘chirildi'));
            $this->logger->log('purchase_request.deleted', $request, [
                'causer' => $user,
                'properties' => ['number' => $request->number, 'title' => $request->title],
            ]);
            $request->delete();
        });
    }

    public function lockEditable(PurchaseRequest $request): PurchaseRequest
    {
        /** @var PurchaseRequest $locked */
        $locked = PurchaseRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();
        if (! $locked->isEditable()) {
            throw new BusinessRuleException(__('So‘rovni faqat «Qoralama» yoki «Qaytarilgan» holatida o‘zgartirish mumkin.'), [], 'not_editable');
        }

        return $locked;
    }

    public function assertPlanUsable(AnnualPlan $plan): void
    {
        if (! $plan->isUsableForRequests()) {
            throw ValidationException::withMessages([
                'annual_plan_id' => __('Xarid so‘rovi faqat tasdiqlangan va yopilmagan yillik talabnoma asosida yaratiladi.'),
            ]);
        }
    }

    /**
     * Bandlar ro‘yxatini to‘liq sinxronlaydi: id bor — yangilanadi, yo‘q — qo‘shiladi, ro‘yxatda yo‘qlari o‘chiriladi.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    public function syncItems(PurchaseRequest $request, array $rows): void
    {
        if ($rows === []) {
            throw ValidationException::withMessages(['items' => __('Kamida bitta band kiritilishi kerak.')]);
        }

        $existing = PurchaseRequestItem::query()->where('purchase_request_id', $request->id)->withCount('reservations')->get()->keyBy('id');
        $planItems = AnnualPlanItem::query()
            ->where('annual_plan_id', $request->annual_plan_id)
            ->whereIn('id', array_map(fn ($r) => (int) $r['annual_plan_item_id'], $rows))
            ->get()
            ->keyBy('id');

        $keep = [];
        foreach (array_values($rows) as $i => $row) {
            /** @var AnnualPlanItem|null $planItem */
            $planItem = $planItems[(int) $row['annual_plan_item_id']] ?? null;
            if (! $planItem) {
                throw ValidationException::withMessages(["items.$i.annual_plan_item_id" => __('Band tanlangan yillik talabnomaga tegishli emas.')]);
            }
            if ($planItem->approved_quantity === null) {
                throw ValidationException::withMessages(["items.$i.annual_plan_item_id" => __('«:name» bandi hali tasdiqlanmagan — limit yo‘q.', ['name' => $planItem->name])]);
            }

            if (! empty($row['id'])) {
                $item = $existing[(int) $row['id']] ?? throw ValidationException::withMessages(["items.$i.id" => __('Band topilmadi.')]);
            } else {
                $item = new PurchaseRequestItem(['purchase_request_id' => $request->id, 'reserved_quantity' => '0']);
            }

            $quantity = Money::normalize((string) $row['quantity'], Money::QUANTITY_SCALE);
            $price = isset($row['unit_price']) && $row['unit_price'] !== '' && $row['unit_price'] !== null
                ? Money::normalize((string) $row['unit_price'])
                : Money::normalize((string) ($planItem->approved_unit_price ?? $planItem->unit_price));
            $reserved = (string) ($item->reserved_quantity ?? '0');
            $planChanged = $item->exists && $item->annual_plan_item_id !== $planItem->id;

            if ($planChanged && Money::isPositive($reserved)) {
                throw ValidationException::withMessages(["items.$i.annual_plan_item_id" => __('Ombordan band qilingan qatorning talabnoma bandini o‘zgartirib bo‘lmaydi. Avval rezervni bekor qiling.')]);
            }
            if (Money::compare($quantity, $reserved) < 0) {
                throw ValidationException::withMessages(["items.$i.quantity" => __('Miqdor ombordan band qilingan miqdordan (:qty) kam bo‘lishi mumkin emas.', ['qty' => $reserved])]);
            }

            $item->fill([
                'annual_plan_item_id' => $planItem->id,
                'catalog_item_id' => $planItem->catalog_item_id,
                'name' => $planItem->name,
                'unit_id' => $planItem->unit_id,
                'specifications' => array_key_exists('specifications', $row) ? $row['specifications'] : ($item->exists ? $item->specifications : $planItem->specifications),
                'quantity' => $quantity,
                'unit_price' => $price,
                'total_amount' => Money::multiply($quantity, $price),
                'comment' => $row['comment'] ?? null,
            ]);
            if ($planChanged || ! $item->exists) {
                $item->stock_available_quantity = null;
                $item->stock_checked_at = null;
                $item->stock_match_confirmed = false;
            }
            $this->fillPurchase($item);
            unset($item->reservations_count);
            $item->save();
            $keep[] = $item->id;
        }

        foreach ($existing as $id => $item) {
            if (in_array($id, $keep, true)) {
                continue;
            }
            if ($item->reservations_count > 0) {
                throw ValidationException::withMessages(['items' => __('«:name» qatori bo‘yicha ombor rezervi mavjud (yoki bo‘lgan) — uni o‘chirib bo‘lmaydi. Rezervni bekor qilib, miqdorni o‘zgartiring.', ['name' => $item->name])]);
            }
            $item->delete();
        }
    }

    /** Umumiy summalar va limit bayroqlari (ko‘rsatish uchun, bloklamasdan). */
    public function recalculate(PurchaseRequest $request): void
    {
        $items = PurchaseRequestItem::query()->where('purchase_request_id', $request->id)->get();
        $limits = $this->limits->check($items->map(fn ($i) => $i->only(['annual_plan_item_id', 'quantity', 'total_amount'])), $request->id);
        $this->applyLimitFlags($request, $items, $limits);

        $request->total_amount = Money::add(...$items->map(fn ($i) => (string) $i->total_amount)->all() ?: ['0']);
        $request->purchase_amount = Money::add(...$items->map(fn ($i) => (string) $i->purchase_amount)->all() ?: ['0']);
        $request->save();
    }

    /**
     * @param  Collection<int, PurchaseRequestItem>  $items
     * @param  array{exceeds: bool, items: array<int, array<string, mixed>>}  $limits
     */
    public function applyLimitFlags(PurchaseRequest $request, $items, array $limits): void
    {
        foreach ($items as $item) {
            $exceeds = (bool) ($limits['items'][$item->annual_plan_item_id]['exceeds'] ?? false);
            if ($item->exceeds_limit !== $exceeds) {
                $item->exceeds_limit = $exceeds;
                $item->save();
            }
        }
        $request->exceeds_limit = $limits['exceeds'];
    }

    /** @return array{exceeds: bool, items: array<int, array<string, mixed>>} */
    public function limitsFor(PurchaseRequest $request, bool $lock = false): array
    {
        $lines = PurchaseRequestItem::query()->where('purchase_request_id', $request->id)
            ->get(['annual_plan_item_id', 'quantity', 'total_amount'])
            ->map(fn ($i) => $i->only(['annual_plan_item_id', 'quantity', 'total_amount']));

        return $this->limits->check($lines, $request->id, $lock);
    }

    /**
     * Ombordagi mavjud qoldiq (barcha faol omborlar). So‘rov tahrirlanadigan bo‘lsa, natija bandda saqlanadi.
     *
     * @return array{catalog_item_id: ?int, warehouses: array<int, array<string, mixed>>, total_available: string, checked_at: ?string}
     */
    public function stockCheck(PurchaseRequestItem $item): array
    {
        if (! $item->catalog_item_id) {
            return ['catalog_item_id' => null, 'warehouses' => [], 'total_available' => Money::zero(Money::QUANTITY_SCALE), 'checked_at' => null];
        }

        $rows = StockBalance::query()
            ->join('warehouses', 'warehouses.id', '=', 'stock_balances.warehouse_id')
            ->where('stock_balances.catalog_item_id', $item->catalog_item_id)
            ->where('warehouses.is_active', true)
            ->whereNull('warehouses.deleted_at')
            ->orderBy('warehouses.name')
            ->get(['stock_balances.*', 'warehouses.name as warehouse_name']);

        $total = Money::zero(Money::QUANTITY_SCALE);
        $warehouses = [];
        foreach ($rows as $row) {
            $available = Money::sub((string) $row->quantity, (string) $row->reserved_quantity, Money::QUANTITY_SCALE);
            if (Money::compare($available, '0') < 0) {
                $available = Money::zero(Money::QUANTITY_SCALE);
            }
            $total = Money::addQty($total, $available);
            $warehouses[] = [
                'warehouse_id' => $row->warehouse_id,
                'warehouse' => $row->warehouse_name,
                'quantity' => (string) $row->quantity,
                'reserved_quantity' => (string) $row->reserved_quantity,
                'available_quantity' => $available,
            ];
        }

        $request = $item->request;
        if ($request && $request->isEditable()) {
            $item->update(['stock_available_quantity' => $total, 'stock_checked_at' => now()]);
        }

        return [
            'catalog_item_id' => $item->catalog_item_id,
            'warehouses' => $warehouses,
            'total_available' => $total,
            'checked_at' => $item->stock_checked_at?->toIso8601ZuluString(),
        ];
    }

    /** Ombordan rezerv: faqat tahrirlanadigan so‘rovda, moslik tasdiqlangandan keyin (C3, C5). */
    public function reserve(PurchaseRequestItem $item, Warehouse $warehouse, string $quantity, bool $matchConfirmed, User $user, ?CatalogItem $stockItem = null): StockReservation
    {
        return DB::transaction(function () use ($item, $warehouse, $quantity, $matchConfirmed, $user, $stockItem) {
            $request = $this->lockEditable($item->request);
            /** @var PurchaseRequestItem $item */
            $item = PurchaseRequestItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();

            $target = $stockItem ?? $item->catalogItem;
            if (! $target) {
                throw new BusinessRuleException(__('Ombordan rezerv qilish uchun ombordagi TMBni tanlang.'), [], 'not_catalog_item');
            }
            if ($stockItem && $stockItem->unit_id !== $item->unit_id) {
                throw new BusinessRuleException(__('Tanlangan TMB o‘lchov birligi so‘rovdagidan farq qiladi.'), [], 'unit_mismatch');
            }
            if (! $matchConfirmed) {
                throw ValidationException::withMessages(['match_confirmed' => __('Ombordagi tovar texnik xususiyatlari so‘rovga mos kelishini tasdiqlang.')]);
            }
            $quantity = Money::normalize($quantity, Money::QUANTITY_SCALE);
            $free = Money::sub((string) $item->quantity, (string) $item->reserved_quantity, Money::QUANTITY_SCALE);
            if (! Money::isPositive($quantity) || Money::compare($quantity, $free) > 0) {
                throw ValidationException::withMessages(['quantity' => __('Rezerv miqdori 0 dan katta va ehtiyojning qolgan qismidan (:qty) oshmasligi kerak.', ['qty' => $free])]);
            }

            $reservation = $this->stock->reserve($warehouse, $target, $quantity, $item, $user);

            $item->stock_match_confirmed = true;
            $this->syncReserved($item);
            $this->recalculate($request);

            $properties = ['item' => $item->name, 'warehouse' => $warehouse->name, 'quantity' => $quantity];
            if ($target->id !== $item->catalog_item_id) {
                $properties['stock_item'] = $target->name;
            }
            $this->logger->log('purchase_request.reserved', $reservation, [
                'context' => $request,
                'causer' => $user,
                'properties' => $properties,
            ]);

            return $reservation;
        });
    }

    public function releaseReservation(StockReservation $reservation, User $user, ?string $comment): void
    {
        DB::transaction(function () use ($reservation, $user, $comment) {
            $item = $reservation->requestItem;
            $movement = $this->stock->release($reservation, $user, $comment);
            $this->syncReserved($item);
            $this->recalculate($item->request);

            if ($movement) {
                $this->logger->log('purchase_request.reservation_released', $reservation, [
                    'context' => $item->request,
                    'causer' => $user,
                    'comment' => $comment,
                    'properties' => ['item' => $item->name, 'quantity' => (string) $movement->quantity],
                ]);
            }
        });
    }

    /** Rad etish / bekor qilish / o‘chirishda: berilmagan barcha rezervlar bo‘shatiladi (C4). */
    public function releaseAll(PurchaseRequest $request, User $user, ?string $comment): void
    {
        $reservations = StockReservation::query()
            ->whereIn('purchase_request_item_id', PurchaseRequestItem::query()->where('purchase_request_id', $request->id)->select('id'))
            ->where('status', 'active')
            ->orderBy('id')
            ->get();
        if ($reservations->isEmpty()) {
            return;
        }

        foreach ($reservations as $reservation) {
            $this->stock->release($reservation, $user, $comment);
        }
        foreach (PurchaseRequestItem::query()->where('purchase_request_id', $request->id)->get() as $item) {
            $this->syncReserved($item);
        }
        $request->purchase_amount = Money::add(...PurchaseRequestItem::query()->where('purchase_request_id', $request->id)->pluck('purchase_amount')->map(fn ($v) => (string) $v)->all() ?: ['0']);
        $this->logger->log('purchase_request.reservations_released', $request, [
            'causer' => $user,
            'comment' => $comment,
            'properties' => ['count' => $reservations->count()],
        ]);
    }

    /** reserved_quantity = ombordan qoplangan qism: faol/berilgan rezervlar + bekor qilinganlarning berilgan qismi. */
    public function syncReserved(PurchaseRequestItem $item): void
    {
        $reserved = (string) StockReservation::query()
            ->where('purchase_request_item_id', $item->id)
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'released' THEN issued_quantity ELSE quantity END), 0) as total")
            ->value('total');
        $item->reserved_quantity = Money::normalize($reserved, Money::QUANTITY_SCALE);
        $this->fillPurchase($item);
        $item->save();
    }

    private function fillPurchase(PurchaseRequestItem $item): void
    {
        $purchase = Money::sub((string) $item->quantity, (string) ($item->reserved_quantity ?? '0'), Money::QUANTITY_SCALE);
        $item->purchase_quantity = $purchase;
        $item->purchase_amount = Money::multiply($purchase, (string) $item->unit_price);
    }
}
