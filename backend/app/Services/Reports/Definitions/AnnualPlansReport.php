<?php

namespace App\Services\Reports\Definitions;

use App\Enums\PurchaseRequestStatus;
use App\Models\AnnualPlan;
use App\Models\User;
use App\Services\Reports\Report;
use App\Services\Reports\ReportFilters;
use App\Support\Money;

/** 1. Yillik talabnomalar hisoboti. */
class AnnualPlansReport extends Report
{
    public function key(): string
    {
        return 'annual-plans';
    }

    public function title(): string
    {
        return 'Yillik talabnomalar hisoboti';
    }

    public function description(): string
    {
        return 'Har bir talabnoma: qatorlar soni, talab qilingan va tasdiqlangan summa, so‘rovlar orqali foydalanilgan summa.';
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
            'organization' => ['label' => 'Tashkilot', 'type' => 'text', 'width' => 26],
            'department' => ['label' => 'Bo‘lim', 'type' => 'text', 'width' => 24],
            'title' => ['label' => 'Nomi', 'type' => 'text', 'width' => 30, 'link' => 'url'],
            'status' => ['label' => 'Holati', 'type' => 'badge', 'width' => 16],
            'version' => ['label' => 'Versiya', 'type' => 'int', 'width' => 8],
            'items_count' => ['label' => 'Qatorlar', 'type' => 'int', 'width' => 9, 'sum' => true],
            'total_amount' => ['label' => 'Talab qilingan summa', 'type' => 'money', 'width' => 18, 'sum' => true],
            'approved_amount' => ['label' => 'Tasdiqlangan summa', 'type' => 'money', 'width' => 18, 'sum' => true],
            'used_amount' => ['label' => 'Foydalanilgan', 'type' => 'money', 'width' => 18, 'sum' => true],
            'used_percent' => ['label' => 'Foydalanish, %', 'type' => 'percent', 'width' => 12],
        ];
    }

    public function rows(User $user, ReportFilters $f): iterable
    {
        $stats = $this->queries->planItems($user, $f)
            ->selectRaw('annual_plans.id as plan_id, COUNT(*) as items_count, SUM(annual_plan_items.total_amount) as total, SUM(annual_plan_items.approved_amount) as approved, SUM(annual_plan_items.executed_before_amount) as executed_before')
            ->groupBy('annual_plans.id')->toBase()->get()->keyBy('plan_id');

        $planIds = $this->queries->plans($user, $f)->select('annual_plans.id');
        $used = $this->queries->requestItems($user, new ReportFilters(categoryId: $f->categoryId))
            ->whereIn('purchase_requests.annual_plan_id', $planIds)
            ->whereNotIn('purchase_requests.status', PurchaseRequestStatus::nonConsuming())
            ->selectRaw('purchase_requests.annual_plan_id as plan_id, SUM(purchase_request_items.total_amount) as amount')
            ->groupBy('purchase_requests.annual_plan_id')->toBase()->pluck('amount', 'plan_id');

        $plans = $this->queries->plans($user, $f)->with(['organization:id,name', 'department:id,name'])
            ->orderBy('annual_plans.year')->orderBy('annual_plans.organization_id')->orderBy('annual_plans.department_id')->get();

        foreach ($plans as $plan) {
            /** @var AnnualPlan $plan */
            $s = $stats[$plan->id] ?? null;
            $approved = Money::normalize((string) ($s->approved ?? '0'));
            // Xarid so‘rovlari + tizimdan oldin bajarilgan qism (talabnoma shaklidagi «Исполненное»)
            $usedAmount = Money::add(Money::normalize((string) ($used[$plan->id] ?? '0')), Money::normalize((string) ($s->executed_before ?? '0')));
            yield [
                'year' => $plan->year,
                'organization' => $plan->organization?->name,
                'department' => $plan->department?->name,
                'title' => $plan->title,
                'url' => "/annual-plans/{$plan->id}",
                'status' => self::badge($plan->status->label(), $plan->status->color()),
                'version' => $plan->version,
                'items_count' => (int) ($s->items_count ?? 0),
                'total_amount' => Money::normalize((string) ($s->total ?? '0')),
                'approved_amount' => $approved,
                'used_amount' => $usedAmount,
                'used_percent' => self::percent($usedAmount, $approved),
            ];
        }
    }

    public function finalizeTotals(array $totals): array
    {
        $totals['used_percent'] = self::percent($totals['used_amount'] ?? '0', $totals['approved_amount'] ?? '0');

        return $totals;
    }
}
