<?php

namespace App\Services\Reports\Definitions;

use App\Enums\PurchaseRequestStatus;
use App\Models\Organization;
use App\Models\User;
use App\Services\Reports\Report;
use App\Services\Reports\ReportFilters;
use App\Support\Money;

/** 2. Tashkilotlar kesimida talablar. */
class ByOrganizationReport extends Report
{
    public function key(): string
    {
        return 'by-organization';
    }

    public function title(): string
    {
        return 'Tashkilotlar kesimida talablar';
    }

    public function description(): string
    {
        return 'Tashkilotlar bo‘yicha talabnoma summalari, xarid so‘rovlari va yakunlangan xaridlar.';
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
            'organization' => ['label' => 'Tashkilot', 'type' => 'text', 'width' => 32],
            'plans_count' => ['label' => 'Talabnomalar', 'type' => 'int', 'width' => 12, 'sum' => true],
            'plan_amount' => ['label' => 'Talab qilingan summa', 'type' => 'money', 'width' => 18, 'sum' => true],
            'approved_amount' => ['label' => 'Tasdiqlangan summa', 'type' => 'money', 'width' => 18, 'sum' => true],
            'requests_count' => ['label' => 'So‘rovlar', 'type' => 'int', 'width' => 10, 'sum' => true],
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
                ->selectRaw('annual_plans.organization_id as org, COUNT(DISTINCT annual_plans.id) as cnt, SUM(annual_plan_items.total_amount) as total, SUM(annual_plan_items.approved_amount) as approved')
                ->groupBy('annual_plans.organization_id')->toBase()->get()->keyBy('org')->all();
        }
        $requests = [];
        if ($user->can('purchase_requests.view')) {
            $requests = $this->queries->requestItems($user, $f)
                ->selectRaw('purchase_requests.organization_id as org, COUNT(DISTINCT purchase_requests.id) as cnt')
                ->selectRaw('SUM(CASE WHEN purchase_requests.status NOT IN (?, ?) THEN purchase_request_items.total_amount ELSE 0 END) as amount', [PurchaseRequestStatus::Rejected->value, PurchaseRequestStatus::Cancelled->value])
                ->selectRaw('SUM(CASE WHEN purchase_requests.status = ? THEN purchase_request_items.total_amount ELSE 0 END) as completed', [PurchaseRequestStatus::Completed->value])
                ->groupBy('purchase_requests.organization_id')->toBase()->get()->keyBy('org')->all();
        }

        $ids = array_unique(array_merge(array_keys($plans), array_keys($requests)));
        $names = Organization::withTrashed()->whereIn('id', $ids)->pluck('name', 'id');
        $rows = [];
        foreach ($ids as $id) {
            $p = $plans[$id] ?? null;
            $r = $requests[$id] ?? null;
            $approved = Money::normalize((string) ($p->approved ?? '0'));
            $completed = Money::normalize((string) ($r->completed ?? '0'));
            $rows[] = [
                'organization' => $names[$id] ?? '—',
                'plans_count' => (int) ($p->cnt ?? 0),
                'plan_amount' => Money::normalize((string) ($p->total ?? '0')),
                'approved_amount' => $approved,
                'requests_count' => (int) ($r->cnt ?? 0),
                'request_amount' => Money::normalize((string) ($r->amount ?? '0')),
                'completed_amount' => $completed,
                'completion_percent' => self::percent($completed, $approved),
            ];
        }
        usort($rows, fn ($a, $b) => strcmp((string) $a['organization'], (string) $b['organization']));

        return $rows;
    }

    public function finalizeTotals(array $totals): array
    {
        $totals['completion_percent'] = self::percent($totals['completed_amount'] ?? '0', $totals['approved_amount'] ?? '0');

        return $totals;
    }
}
