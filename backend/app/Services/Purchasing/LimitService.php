<?php

namespace App\Services\Purchasing;

use App\Models\AnnualPlanItem;
use App\Services\Planning\PlanUsageService;
use App\Support\Money;

/**
 * Yillik talabnoma limiti: oxirgi tasdiqlangan miqdor/summa − boshqa (yuborilgan) so‘rovlarda ishlatilgan.
 * Bir so‘rovda bitta talabnoma bandi bir necha qatorda bo‘lsa, ular jamlanadi.
 */
class LimitService
{
    public function __construct(private readonly PlanUsageService $usage) {}

    /**
     * @param  iterable<array{annual_plan_item_id: int, quantity: string, total_amount: string}>  $lines
     * @param  bool  $lock  plan bandlari qatorlarini FOR UPDATE bilan bloklash (yuborish tranzaksiyasida)
     * @return array{exceeds: bool, items: array<int, array<string, mixed>>}
     */
    public function check(iterable $lines, ?int $exceptRequestId = null, bool $lock = false): array
    {
        $requested = [];
        foreach ($lines as $line) {
            $id = (int) $line['annual_plan_item_id'];
            $requested[$id] ??= ['quantity' => Money::zero(Money::QUANTITY_SCALE), 'amount' => Money::zero()];
            $requested[$id]['quantity'] = Money::addQty($requested[$id]['quantity'], (string) $line['quantity']);
            $requested[$id]['amount'] = Money::add($requested[$id]['amount'], (string) $line['total_amount']);
        }
        if ($requested === []) {
            return ['exceeds' => false, 'items' => []];
        }

        $ids = array_keys($requested);
        sort($ids);
        $planItems = AnnualPlanItem::query()->whereIn('id', $ids)->orderBy('id')
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->get(['id', 'line_no', 'name', 'approved_quantity', 'approved_amount'])
            ->keyBy('id');
        // Bandlar bloklangandan keyin o‘qiladi (READ COMMITTED) — parallel yuborilgan so‘rovlar hisobga olinadi
        $used = $this->usage->usage($ids, $exceptRequestId);

        $result = [];
        $exceeds = false;
        foreach ($ids as $id) {
            $planItem = $planItems[$id] ?? null;
            $approvedQty = Money::normalize($planItem?->approved_quantity ?? '0', Money::QUANTITY_SCALE);
            $approvedAmount = Money::normalize($planItem?->approved_amount ?? '0');
            $remainingQty = Money::sub($approvedQty, $used[$id]['quantity'], Money::QUANTITY_SCALE);
            $remainingAmount = Money::sub($approvedAmount, $used[$id]['amount']);
            $qtyExceeded = Money::compare($requested[$id]['quantity'], $remainingQty) > 0;
            $amountExceeded = Money::compare($requested[$id]['amount'], $remainingAmount) > 0;
            $exceeds = $exceeds || $qtyExceeded || $amountExceeded;

            $result[$id] = [
                'annual_plan_item_id' => $id,
                'line_no' => $planItem?->line_no,
                'name' => $planItem?->name,
                'approved_quantity' => $approvedQty,
                'used_quantity' => $used[$id]['quantity'],
                'remaining_quantity' => $remainingQty,
                'requested_quantity' => $requested[$id]['quantity'],
                'approved_amount' => $approvedAmount,
                'used_amount' => $used[$id]['amount'],
                'remaining_amount' => $remainingAmount,
                'requested_amount' => $requested[$id]['amount'],
                'quantity_exceeded' => $qtyExceeded,
                'amount_exceeded' => $amountExceeded,
                'exceeds' => $qtyExceeded || $amountExceeded,
            ];
        }

        return ['exceeds' => $exceeds, 'items' => $result];
    }
}
