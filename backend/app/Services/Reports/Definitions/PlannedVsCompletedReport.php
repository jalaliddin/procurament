<?php

namespace App\Services\Reports\Definitions;

use App\Enums\PurchaseRequestStatus;
use App\Models\AnnualPlanItem;
use App\Models\User;
use App\Services\Reports\Report;
use App\Services\Reports\ReportFilters;
use App\Support\Money;

/** 9. Rejalashtirilgan va yakunlangan xaridlar (talabnoma qatori kesimida). */
class PlannedVsCompletedReport extends Report
{
    public function key(): string
    {
        return 'planned-vs-completed';
    }

    public function title(): string
    {
        return 'Rejalashtirilgan va yakunlangan xaridlar';
    }

    public function description(): string
    {
        return 'Talabnomaning har bir qatori: tasdiqlangan reja, so‘ralgan va yakunlangan miqdor/summa, qoldiq limit.';
    }

    public function permissions(): array
    {
        return ['annual_plans.view'];
    }

    public function filters(): array
    {
        return ['year', 'organization', 'department', 'category'];
    }

    public function columns(): array
    {
        return [
            'year' => ['label' => 'Yil', 'type' => 'year', 'width' => 7],
            'department' => ['label' => 'Bo‘lim', 'type' => 'text', 'width' => 22, 'link' => 'url'],
            'line_no' => ['label' => '№', 'type' => 'int', 'width' => 5],
            'name' => ['label' => 'TMB / xizmat', 'type' => 'text', 'width' => 30],
            'category' => ['label' => 'Kategoriya', 'type' => 'text', 'width' => 18],
            'unit' => ['label' => 'Birlik', 'type' => 'text', 'width' => 8],
            'planned_qty' => ['label' => 'Reja miqdori', 'type' => 'qty', 'width' => 11],
            'planned_amount' => ['label' => 'Reja summasi', 'type' => 'money', 'width' => 16, 'sum' => true],
            'requested_qty' => ['label' => 'So‘ralgan miqdor', 'type' => 'qty', 'width' => 11],
            'requested_amount' => ['label' => 'So‘ralgan summa', 'type' => 'money', 'width' => 16, 'sum' => true],
            'completed_qty' => ['label' => 'Yakunlangan miqdor', 'type' => 'qty', 'width' => 11],
            'completed_amount' => ['label' => 'Yakunlangan summa', 'type' => 'money', 'width' => 16, 'sum' => true],
            'executed_before_amount' => ['label' => 'Tizimdan oldin bajarilgan', 'type' => 'money', 'width' => 16, 'sum' => true],
            'remaining_amount' => ['label' => 'Qoldiq limit', 'type' => 'money', 'width' => 16, 'sum' => true],
            'completion_percent' => ['label' => 'Bajarilish, %', 'type' => 'percent', 'width' => 11],
        ];
    }

    public function rows(User $user, ReportFilters $f): iterable
    {
        $itemIds = $this->queries->planItems($user, $f)->select('annual_plan_items.id');
        $usage = $this->queries->requestItems($user, new ReportFilters)
            ->whereIn('purchase_request_items.annual_plan_item_id', $itemIds)
            ->whereNotIn('purchase_requests.status', PurchaseRequestStatus::nonConsuming())
            ->selectRaw('purchase_request_items.annual_plan_item_id as i')
            ->selectRaw('SUM(purchase_request_items.quantity) as req_qty, SUM(purchase_request_items.total_amount) as req_amount')
            ->selectRaw('SUM(CASE WHEN purchase_requests.status = ? THEN purchase_request_items.quantity ELSE 0 END) as done_qty', [PurchaseRequestStatus::Completed->value])
            ->selectRaw('SUM(CASE WHEN purchase_requests.status = ? THEN purchase_request_items.total_amount ELSE 0 END) as done_amount', [PurchaseRequestStatus::Completed->value])
            ->groupBy('purchase_request_items.annual_plan_item_id')->toBase()->get()->keyBy('i');

        $paths = self::categoryPaths();
        $items = $this->queries->planItems($user, $f)
            ->with(['plan' => fn ($q) => $q->withTrashed()->with('department:id,name'), 'unit:id,short_name'])
            ->orderBy('annual_plans.year')->orderBy('annual_plans.department_id')->orderBy('annual_plan_items.line_no')
            ->select('annual_plan_items.*')->get();

        foreach ($items as $item) {
            /** @var AnnualPlanItem $item */
            $u = $usage[$item->id] ?? null;
            $plannedAmount = Money::normalize((string) ($item->approved_amount ?? $item->total_amount));
            $requested = Money::normalize((string) ($u->req_amount ?? '0'));
            $done = Money::normalize((string) ($u->done_amount ?? '0'));
            $before = Money::normalize((string) $item->executed_before_amount);
            yield [
                'year' => $item->plan?->year,
                'department' => $item->plan?->department?->name,
                'url' => $item->plan ? "/annual-plans/{$item->plan->id}" : null,
                'line_no' => $item->line_no,
                'name' => $item->name,
                'category' => $paths[$item->category_id] ?? null,
                'unit' => $item->unit?->short_name,
                'planned_qty' => (string) ($item->approved_quantity ?? $item->quantity),
                'planned_amount' => $plannedAmount,
                'requested_qty' => Money::normalize((string) ($u->req_qty ?? '0'), Money::QUANTITY_SCALE),
                'requested_amount' => $requested,
                'completed_qty' => Money::normalize((string) ($u->done_qty ?? '0'), Money::QUANTITY_SCALE),
                'completed_amount' => $done,
                'executed_before_amount' => $before,
                'remaining_amount' => Money::sub(Money::sub($plannedAmount, $requested), $before),
                'completion_percent' => self::percent(Money::add($done, $before), $plannedAmount),
            ];
        }
    }

    public function finalizeTotals(array $totals): array
    {
        $totals['completion_percent'] = self::percent($totals['completed_amount'] ?? '0', $totals['planned_amount'] ?? '0');

        return $totals;
    }
}
