<?php

namespace App\Services\Reports\Definitions;

use App\Enums\PurchaseRequestStatus;
use App\Models\User;
use App\Services\Reports\Report;
use App\Services\Reports\ReportFilters;
use App\Support\Money;

/** 3. Kategoriya kesimida talablar. */
class ByCategoryReport extends Report
{
    public function key(): string
    {
        return 'by-category';
    }

    public function title(): string
    {
        return 'Kategoriya kesimida talablar';
    }

    public function description(): string
    {
        return 'TMB kategoriyalari bo‘yicha talabnoma, so‘rov va yakunlangan xarid summalari.';
    }

    public function permissions(): array
    {
        return ['annual_plans.view', 'purchase_requests.view'];
    }

    public function filters(): array
    {
        return ['year', 'organization', 'department', 'category'];
    }

    public function columns(): array
    {
        return [
            'category' => ['label' => 'Kategoriya', 'type' => 'text', 'width' => 36],
            'plan_lines' => ['label' => 'Talabnoma qatorlari', 'type' => 'int', 'width' => 12, 'sum' => true],
            'plan_amount' => ['label' => 'Talab qilingan summa', 'type' => 'money', 'width' => 18, 'sum' => true],
            'approved_amount' => ['label' => 'Tasdiqlangan summa', 'type' => 'money', 'width' => 18, 'sum' => true],
            'request_lines' => ['label' => 'So‘rov qatorlari', 'type' => 'int', 'width' => 12, 'sum' => true],
            'request_amount' => ['label' => 'So‘rovlar summasi', 'type' => 'money', 'width' => 18, 'sum' => true],
            'completed_amount' => ['label' => 'Yakunlangan xaridlar', 'type' => 'money', 'width' => 18, 'sum' => true],
            'completion_percent' => ['label' => 'Bajarilish, %', 'type' => 'percent', 'width' => 12],
        ];
    }

    public function rows(User $user, ReportFilters $f): iterable
    {
        $plans = [];
        if ($user->can('annual_plans.view')) {
            $plans = $this->queries->planItems($user, $f)
                ->selectRaw('COALESCE(annual_plan_items.category_id, 0) as cat, COUNT(*) as cnt, SUM(annual_plan_items.total_amount) as total, SUM(annual_plan_items.approved_amount) as approved')
                ->groupByRaw('COALESCE(annual_plan_items.category_id, 0)')->toBase()->get()->keyBy('cat')->all();
        }
        $requests = [];
        if ($user->can('purchase_requests.view')) {
            $requests = $this->queries->requestItems($user, $f)
                ->leftJoin('catalog_items as rci', 'rci.id', '=', 'purchase_request_items.catalog_item_id')
                ->leftJoin('annual_plan_items as rpi', 'rpi.id', '=', 'purchase_request_items.annual_plan_item_id')
                ->selectRaw('COALESCE(rci.category_id, rpi.category_id, 0) as cat, COUNT(*) as cnt')
                ->selectRaw('SUM(CASE WHEN purchase_requests.status NOT IN (?, ?) THEN purchase_request_items.total_amount ELSE 0 END) as amount', [PurchaseRequestStatus::Rejected->value, PurchaseRequestStatus::Cancelled->value])
                ->selectRaw('SUM(CASE WHEN purchase_requests.status = ? THEN purchase_request_items.total_amount ELSE 0 END) as completed', [PurchaseRequestStatus::Completed->value])
                ->groupByRaw('COALESCE(rci.category_id, rpi.category_id, 0)')->toBase()->get()->keyBy('cat')->all();
        }

        $paths = self::categoryPaths();
        $rows = [];
        foreach (array_unique(array_merge(array_keys($plans), array_keys($requests))) as $id) {
            $p = $plans[$id] ?? null;
            $r = $requests[$id] ?? null;
            $approved = Money::normalize((string) ($p->approved ?? '0'));
            $completed = Money::normalize((string) ($r->completed ?? '0'));
            $rows[] = [
                'category' => (int) $id === 0 ? 'Kategoriyasiz' : ($paths[$id] ?? '—'),
                'plan_lines' => (int) ($p->cnt ?? 0),
                'plan_amount' => Money::normalize((string) ($p->total ?? '0')),
                'approved_amount' => $approved,
                'request_lines' => (int) ($r->cnt ?? 0),
                'request_amount' => Money::normalize((string) ($r->amount ?? '0')),
                'completed_amount' => $completed,
                'completion_percent' => self::percent($completed, $approved),
            ];
        }
        usort($rows, fn ($a, $b) => strcmp($a['category'], $b['category']));

        return $rows;
    }

    public function finalizeTotals(array $totals): array
    {
        $totals['completion_percent'] = self::percent($totals['completed_amount'] ?? '0', $totals['approved_amount'] ?? '0');

        return $totals;
    }
}
