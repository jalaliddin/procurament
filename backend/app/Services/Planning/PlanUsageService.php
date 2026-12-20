<?php

namespace App\Services\Planning;

use App\Enums\PurchaseRequestStatus;
use App\Models\AnnualPlanItem;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Talabnoma bandlari bo‘yicha ishlatilgan miqdor va summa: xarid so‘rovlarida band qilingani
 * va tizimdan oldin bajarilgani (talabnoma shaklidagi «Исполненное Кол-во»).
 * Qoralama, qaytarilgan, rad etilgan va bekor qilingan so‘rovlar limitni egallamaydi.
 */
class PlanUsageService
{
    /**
     * Ulanish READ COMMITTED rejimida: chaqiruvchi talabnoma bandlarini oldin lockForUpdate bilan
     * bloklagan bo‘lsa, bu o‘qish parallel tranzaksiyalarning tasdiqlangan natijasini ko‘radi.
     *
     * @param  int[]  $itemIds
     * @return array<int, array{quantity: string, amount: string}>
     */
    public function usage(array $itemIds, ?int $exceptRequestId = null): array
    {
        if ($itemIds === []) {
            return [];
        }

        $rows = DB::table('purchase_request_items as pri')
            ->join('purchase_requests as pr', 'pr.id', '=', 'pri.purchase_request_id')
            ->whereIn('pri.annual_plan_item_id', $itemIds)
            ->whereNotIn('pr.status', PurchaseRequestStatus::nonConsuming())
            ->whereNull('pr.deleted_at')
            ->when($exceptRequestId, fn ($q) => $q->where('pr.id', '!=', $exceptRequestId))
            ->groupBy('pri.annual_plan_item_id')
            ->selectRaw('pri.annual_plan_item_id as id, COALESCE(SUM(pri.quantity),0) as quantity, COALESCE(SUM(pri.total_amount),0) as amount')
            ->get();

        $result = [];
        foreach ($itemIds as $id) {
            $result[$id] = ['quantity' => Money::zero(Money::QUANTITY_SCALE), 'amount' => Money::zero()];
        }
        $before = DB::table('annual_plan_items')->whereIn('id', $itemIds)
            ->where(fn ($q) => $q->where('executed_before_quantity', '>', 0)->orWhere('executed_before_amount', '>', 0))
            ->get(['id', 'executed_before_quantity', 'executed_before_amount']);
        foreach ($before as $row) {
            $result[(int) $row->id] = [
                'quantity' => Money::normalize((string) $row->executed_before_quantity, Money::QUANTITY_SCALE),
                'amount' => Money::normalize((string) $row->executed_before_amount),
            ];
        }
        foreach ($rows as $row) {
            $id = (int) $row->id;
            $result[$id] = [
                'quantity' => Money::addQty($result[$id]['quantity'], (string) $row->quantity),
                'amount' => Money::add($result[$id]['amount'], (string) $row->amount),
            ];
        }

        return $result;
    }

    /** @return array{quantity: string, amount: string} */
    public function forItem(AnnualPlanItem $item): array
    {
        return $this->usage([$item->id])[$item->id];
    }
}
