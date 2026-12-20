<?php

namespace App\Services\Stock;

use App\Enums\StockMovementType;
use App\Exceptions\BusinessRuleException;
use App\Models\CatalogItem;
use App\Models\PurchaseRequestItem;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DocumentNumberService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Ombor qoldig‘ini o‘zgartiradigan yagona joy. Har bir amal:
 *  1) balans qatorini bloklaydi (SELECT … FOR UPDATE),
 *  2) mavjud qoldiqni tekshiradi (manfiy qoldiq va ortiqcha rezervga yo‘l qo‘ymaydi),
 *  3) balansni yangilaydi va jurnalga `balance_after` bilan yozadi.
 * Bazadagi CHECK cheklovlari — oxirgi himoya chizig‘i.
 */
class StockService
{
    public function __construct(private readonly DocumentNumberService $numbers) {}

    public function receipt(Warehouse $warehouse, CatalogItem $item, string $quantity, ?string $unitPrice, User $user, array $meta = []): StockMovement
    {
        return $this->change($warehouse, $item, StockMovementType::Receipt, $quantity, $user, $meta + ['unit_price' => $unitPrice]);
    }

    public function initial(Warehouse $warehouse, CatalogItem $item, string $quantity, ?string $unitPrice, User $user, array $meta = []): StockMovement
    {
        return $this->change($warehouse, $item, StockMovementType::Initial, $quantity, $user, $meta + ['unit_price' => $unitPrice]);
    }

    public function issue(Warehouse $warehouse, CatalogItem $item, string $quantity, User $user, array $meta = []): StockMovement
    {
        return $this->change($warehouse, $item, StockMovementType::Issue, $quantity, $user, $meta);
    }

    /** Inventarizatsiya tuzatishi: increase — qo‘shish, decrease — kamaytirish (faqat bo‘sh qoldiqdan). */
    public function adjust(Warehouse $warehouse, CatalogItem $item, string $quantity, string $direction, User $user, array $meta = []): StockMovement
    {
        return $this->change($warehouse, $item, StockMovementType::Adjustment, $quantity, $user, $meta + ['direction' => $direction]);
    }

    /** So‘rov bandi uchun rezerv: mavjud (rezerv qilinmagan) qoldiqdan oshmasligi kerak. */
    public function reserve(Warehouse $warehouse, CatalogItem $item, string $quantity, PurchaseRequestItem $requestItem, User $user): StockReservation
    {
        return DB::transaction(function () use ($warehouse, $item, $quantity, $requestItem, $user) {
            $reservation = StockReservation::create([
                'warehouse_id' => $warehouse->id,
                'catalog_item_id' => $item->id,
                'purchase_request_item_id' => $requestItem->id,
                'quantity' => Money::normalize($quantity, Money::QUANTITY_SCALE),
                'issued_quantity' => '0',
                'status' => 'active',
                'user_id' => $user->id,
            ]);
            $this->change($warehouse, $item, StockMovementType::Reserve, $quantity, $user, ['reference' => $reservation]);

            return $reservation;
        }, 3);
    }

    /** Berilmagan rezervni bo‘shatadi. Rezerv allaqachon yopilgan bo‘lsa — hech narsa qilmaydi. */
    public function release(StockReservation $reservation, User $user, ?string $comment = null): ?StockMovement
    {
        return DB::transaction(function () use ($reservation, $user, $comment) {
            /** @var StockReservation $reservation */
            $reservation = StockReservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if ($reservation->status !== 'active') {
                return null;
            }
            $remaining = $reservation->remainingQuantity();
            $reservation->update(['status' => Money::isPositive((string) $reservation->issued_quantity) ? 'issued' : 'released']);
            if (! Money::isPositive($remaining)) {
                return null;
            }

            return $this->change($reservation->warehouse, $reservation->catalogItem, StockMovementType::Release, $remaining, $user, [
                'reference' => $reservation, 'comment' => $comment,
            ]);
        }, 3);
    }

    /** Rezervdan amalda berish (ombor mudiri). To‘liq berilganda rezerv yopiladi. */
    public function issueReserved(StockReservation $reservation, ?string $quantity, User $user, ?string $comment = null, ?string $documentNumber = null): StockMovement
    {
        return DB::transaction(function () use ($reservation, $quantity, $user, $comment, $documentNumber) {
            /** @var StockReservation $reservation */
            $reservation = StockReservation::query()->whereKey($reservation->id)->lockForUpdate()->firstOrFail();
            if ($reservation->status !== 'active') {
                throw new BusinessRuleException(__('Rezerv faol emas (berilgan yoki bekor qilingan).'), [], 'reservation_closed');
            }
            $remaining = $reservation->remainingQuantity();
            $quantity = $quantity !== null ? Money::normalize($quantity, Money::QUANTITY_SCALE) : $remaining;
            if (! Money::isPositive($quantity) || Money::compare($quantity, $remaining) > 0) {
                throw new BusinessRuleException(__('Berish miqdori rezervdagi qoldiqdan (:qty) oshmasligi kerak.', ['qty' => $remaining]), [], 'invalid_quantity');
            }

            $issued = Money::addQty((string) $reservation->issued_quantity, $quantity);
            $reservation->update([
                'issued_quantity' => $issued,
                'status' => Money::compare($issued, (string) $reservation->quantity) >= 0 ? 'issued' : 'active',
            ]);

            return $this->change($reservation->warehouse, $reservation->catalogItem, StockMovementType::IssueReserved, $quantity, $user, [
                'reference' => $reservation,
                'comment' => $comment,
                // Hujjat raqami berilmasa — jurnal yozuvining o‘z raqami (OB-YYYY-NNNNN) berish hujjati bo‘ladi.
                'document_number' => $documentNumber ?: null,
                'number_as_document' => ! $documentNumber,
            ]);
        }, 3);
    }

    public function lockBalance(int $warehouseId, int $catalogItemId): StockBalance
    {
        $query = fn () => StockBalance::query()->where('warehouse_id', $warehouseId)->where('catalog_item_id', $catalogItemId);
        // Mavjud qatorga INSERT IGNORE shared lock oladi → FOR UPDATE bilan deadlock. Shuning uchun avval bloklamasdan tekshiramiz.
        if ($query()->exists()) {
            return $query()->lockForUpdate()->firstOrFail();
        }
        StockBalance::query()->insertOrIgnore([
            'warehouse_id' => $warehouseId,
            'catalog_item_id' => $catalogItemId,
            'quantity' => 0,
            'reserved_quantity' => 0,
            'currency' => config('procurement.currency', 'UZS'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $query()->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array{unit_price?: ?string, direction?: string, reference?: ?Model, document_number?: ?string, comment?: ?string}  $meta
     */
    private function change(Warehouse $warehouse, CatalogItem $item, StockMovementType $type, string $quantity, User $user, array $meta = []): StockMovement
    {
        $quantity = Money::normalize($quantity, Money::QUANTITY_SCALE);
        if (! Money::isPositive($quantity)) {
            throw new BusinessRuleException(__('Miqdor 0 dan katta bo‘lishi kerak.'), [], 'invalid_quantity');
        }

        return DB::transaction(function () use ($warehouse, $item, $type, $quantity, $user, $meta) {
            if (! $warehouse->is_active && in_array($type, [StockMovementType::Receipt, StockMovementType::Initial, StockMovementType::Reserve], true)) {
                throw new BusinessRuleException(__('Ombor nofaol — kirim va rezerv qilib bo‘lmaydi.'), [], 'warehouse_inactive');
            }

            $balance = $this->lockBalance($warehouse->id, $item->id);
            $available = $balance->availableQuantity();
            $reserved = (string) $balance->reserved_quantity;
            $zero = Money::zero(Money::QUANTITY_SCALE);

            [$qtyChange, $reservedChange] = match ($type) {
                StockMovementType::Initial, StockMovementType::Receipt => [$quantity, $zero],
                StockMovementType::Issue => [$this->negate($quantity), $zero],
                StockMovementType::Adjustment => [($meta['direction'] ?? 'increase') === 'decrease' ? $this->negate($quantity) : $quantity, $zero],
                StockMovementType::Reserve => [$zero, $quantity],
                StockMovementType::Release => [$zero, $this->negate($quantity)],
                StockMovementType::IssueReserved => [$this->negate($quantity), $this->negate($quantity)],
            };

            // Bo‘sh (rezerv qilinmagan) qoldiqdan oshib ketmaslik
            $needsFree = in_array($type, [StockMovementType::Issue, StockMovementType::Reserve], true)
                || ($type === StockMovementType::Adjustment && Money::isNegative($qtyChange));
            if ($needsFree && Money::compare($quantity, $available) > 0) {
                throw new BusinessRuleException(
                    __('Omborda yetarli bo‘sh qoldiq yo‘q: mavjud :available, so‘ralgan :qty.', ['available' => $available, 'qty' => $quantity]),
                    [], 'insufficient_stock', ['available' => $available, 'requested' => $quantity]
                );
            }
            if (in_array($type, [StockMovementType::Release, StockMovementType::IssueReserved], true) && Money::compare($quantity, $reserved) > 0) {
                throw new BusinessRuleException(__('Rezervdagi qoldiq yetarli emas.'), [], 'insufficient_reserved');
            }

            $newQuantity = Money::addQty((string) $balance->quantity, $qtyChange);
            $newReserved = Money::addQty($reserved, $reservedChange);
            $unitPrice = isset($meta['unit_price']) && $meta['unit_price'] !== null && $meta['unit_price'] !== '' ? Money::normalize($meta['unit_price']) : null;

            $balance->quantity = $newQuantity;
            $balance->reserved_quantity = $newReserved;
            if ($unitPrice !== null) {
                $balance->last_unit_price = $unitPrice;
            }
            $balance->save();

            $reference = $meta['reference'] ?? null;

            $number = $this->numbers->next('OB');

            return StockMovement::create([
                'number' => $number,
                'warehouse_id' => $warehouse->id,
                'catalog_item_id' => $item->id,
                'type' => $type,
                'quantity' => $quantity,
                'quantity_change' => $qtyChange,
                'reserved_change' => $reservedChange,
                'balance_after' => $newQuantity,
                'reserved_after' => $newReserved,
                'unit_price' => $unitPrice,
                'currency' => $balance->currency,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'document_number' => ($meta['number_as_document'] ?? false) ? $number : ($meta['document_number'] ?? null),
                'comment' => $meta['comment'] ?? null,
                'user_id' => $user->id,
            ]);
        }, 3);
    }

    private function negate(string $value): string
    {
        return Money::sub('0', $value, Money::QUANTITY_SCALE);
    }
}
