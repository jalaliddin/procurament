<?php

namespace App\Services\Reports;

use App\Enums\AssignmentStatus;
use App\Enums\PurchaseRequestStatus;
use App\Enums\StageStatus;
use App\Models\Organization;
use App\Models\ProcurementAssignment;
use App\Models\RequestStatus;
use App\Models\User;
use App\Services\SettingsService;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Dashboard KPI va grafiklari. Har bir bo‘lim faqat tegishli ruxsat bo‘lganda hisoblanadi;
 * barcha raqamlar ReportQueries orqali — foydalanuvchi ko‘rish doirasida.
 */
class DashboardService
{
    private const IN_APPROVAL = [
        PurchaseRequestStatus::SubmittedToHead->value,
        PurchaseRequestStatus::ProcurementReview->value,
        PurchaseRequestStatus::ProcurementAgreed->value,
    ];

    /** Summalarga kirmaydigan statuslar (status filtri tanlanmagan bo‘lsa). */
    private const AMOUNT_EXCLUDED = [PurchaseRequestStatus::Rejected->value, PurchaseRequestStatus::Cancelled->value];

    private const OPEN_STAGES = [StageStatus::Pending->value, StageStatus::InProgress->value];

    public function __construct(
        private readonly ReportQueries $queries,
        private readonly SettingsService $settings,
    ) {}

    public function build(User $user, ReportFilters $f): array
    {
        $tz = config('app.display_timezone');
        $today = CarbonImmutable::now($tz)->toDateString();
        $sections = [
            'plans' => $user->can('annual_plans.view'),
            'requests' => $user->can('purchase_requests.view'),
            'procurement' => $user->can('procurement.view'),
            'stock' => $user->can('stock.view'),
        ];

        $kpi = [];
        $charts = [];

        if ($sections['plans']) {
            $kpi += $this->planKpi($user, $f);
        }
        if ($sections['requests']) {
            $kpi += $this->requestKpi($user, $f);
            $charts['requests_by_month'] = $this->requestsByMonth($user, $f);
            $charts['requests_by_status'] = $this->requestsByStatus($user, $f);
        }
        if ($sections['plans'] || $sections['requests']) {
            $charts['amount_by_organization'] = $this->amountByOrganization($user, $f, $sections['plans'], $sections['requests']);
        }
        if ($sections['procurement']) {
            $kpi += $this->assignmentKpi($user, $f, $today);
            $charts['deadlines'] = $this->deadlines($user, $f, $today);
        }
        if ($sections['stock']) {
            $kpi += $this->stockKpi($user, $f);
        }

        return [
            'year' => $f->year,
            'today' => $today,
            'sections' => $sections,
            'kpi' => $kpi,
            'charts' => $charts,
        ];
    }

    private function planKpi(User $user, ReportFilters $f): array
    {
        $amounts = $this->queries->planItems($user, $f)
            ->selectRaw('COALESCE(SUM(annual_plan_items.total_amount), 0) as total, COALESCE(SUM(annual_plan_items.approved_amount), 0) as approved')
            ->toBase()->first();

        return [
            'plans_count' => $this->queries->plans($user, $f)->count(),
            'plans_amount' => Money::normalize((string) $amounts->total),
            'plans_approved_amount' => Money::normalize((string) $amounts->approved),
        ];
    }

    private function requestKpi(User $user, ReportFilters $f): array
    {
        $counts = $this->queries->requests($user, $f)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN purchase_requests.status IN ('.$this->placeholders(self::IN_APPROVAL).') THEN 1 ELSE 0 END) as in_approval', self::IN_APPROVAL)
            ->selectRaw('SUM(CASE WHEN purchase_requests.status = ? THEN 1 ELSE 0 END) as awaiting_edo_letter', [PurchaseRequestStatus::ProcurementAgreed->value])
            ->selectRaw('SUM(CASE WHEN purchase_requests.status = ? THEN 1 ELSE 0 END) as completed', [PurchaseRequestStatus::Completed->value])
            ->toBase()->first();

        $amount = $this->amountItems($user, $f)
            ->selectRaw('COALESCE(SUM(purchase_request_items.total_amount), 0) as total')->toBase()->value('total');

        return [
            'requests_total' => (int) $counts->total,
            'requests_amount' => Money::normalize((string) $amount),
            'requests_in_approval' => (int) $counts->in_approval,
            'requests_awaiting_edo_letter' => (int) $counts->awaiting_edo_letter,
            'requests_completed' => (int) $counts->completed,
        ];
    }

    /** @return array<int, array{month: int, count: int, amount: string}> */
    private function requestsByMonth(User $user, ReportFilters $f): array
    {
        $counts = $this->queries->requests($user, $f)
            ->selectRaw('MONTH(purchase_requests.request_date) as m, COUNT(*) as c')
            ->groupByRaw('MONTH(purchase_requests.request_date)')->toBase()->pluck('c', 'm');
        $amounts = $this->amountItems($user, $f)
            ->selectRaw('MONTH(purchase_requests.request_date) as m, SUM(purchase_request_items.total_amount) as a')
            ->groupByRaw('MONTH(purchase_requests.request_date)')->toBase()->pluck('a', 'm');

        return array_map(fn (int $m) => [
            'month' => $m,
            'count' => (int) ($counts[$m] ?? 0),
            'amount' => Money::normalize((string) ($amounts[$m] ?? '0')),
        ], range(1, 12));
    }

    /** @return array<int, array{status: string, label: string, color: string, count: int}> */
    private function requestsByStatus(User $user, ReportFilters $f): array
    {
        $counts = $this->queries->requests($user, $f)
            ->selectRaw('purchase_requests.status as s, COUNT(*) as c')
            ->groupBy('purchase_requests.status')->toBase()->pluck('c', 's');

        $result = [];
        foreach (RequestStatus::map() as $code => $meta) {
            if ($code === PurchaseRequestStatus::Draft->value || ! isset($counts[$code])) {
                continue;
            }
            $result[] = ['status' => $code, 'label' => $meta['name'], 'color' => $meta['color'], 'count' => (int) $counts[$code]];
        }

        return $result;
    }

    /** Tashkilotlar kesimida: talabnoma summasi va so‘rovlar summasi (top 10). */
    private function amountByOrganization(User $user, ReportFilters $f, bool $plans, bool $requests): array
    {
        $planAmounts = $plans ? $this->queries->planItems($user, $f)
            ->selectRaw('annual_plans.organization_id as o, SUM(annual_plan_items.total_amount) as a')
            ->groupBy('annual_plans.organization_id')->toBase()->pluck('a', 'o')->all() : [];
        $requestAmounts = $requests ? $this->amountItems($user, $f)
            ->selectRaw('purchase_requests.organization_id as o, SUM(purchase_request_items.total_amount) as a')
            ->groupBy('purchase_requests.organization_id')->toBase()->pluck('a', 'o')->all() : [];

        $ids = array_unique(array_merge(array_keys($planAmounts), array_keys($requestAmounts)));
        $names = Organization::withTrashed()->whereIn('id', $ids)->pluck('name', 'id');

        $rows = array_map(fn ($id) => [
            'organization_id' => (int) $id,
            'name' => $names[$id] ?? '—',
            'plan_amount' => $plans ? Money::normalize((string) ($planAmounts[$id] ?? '0')) : null,
            'request_amount' => $requests ? Money::normalize((string) ($requestAmounts[$id] ?? '0')) : null,
        ], $ids);

        usort($rows, fn ($a, $b) => Money::compare(
            Money::max($b['plan_amount'] ?? '0', $b['request_amount'] ?? '0'),
            Money::max($a['plan_amount'] ?? '0', $a['request_amount'] ?? '0'),
        ) ?: strcmp($a['name'], $b['name']));

        return array_slice($rows, 0, 10);
    }

    private function assignmentKpi(User $user, ReportFilters $f, string $today): array
    {
        $counts = $this->queries->assignments($user, $f)
            ->selectRaw('SUM(CASE WHEN procurement_assignments.status != ? THEN 1 ELSE 0 END) as sent', [AssignmentStatus::Cancelled->value])
            ->selectRaw('SUM(CASE WHEN procurement_assignments.status = ? THEN 1 ELSE 0 END) as new_count', [AssignmentStatus::New->value])
            ->selectRaw('SUM(CASE WHEN procurement_assignments.status IN (?, ?) THEN 1 ELSE 0 END) as in_progress', [AssignmentStatus::Accepted->value, AssignmentStatus::InProgress->value])
            ->selectRaw('SUM(CASE WHEN procurement_assignments.status = ? THEN 1 ELSE 0 END) as completed', [AssignmentStatus::Completed->value])
            ->toBase()->first();

        return [
            'assignments_sent' => (int) $counts->sent,
            'assignments_new' => (int) $counts->new_count,
            'assignments_in_progress' => (int) $counts->in_progress,
            'assignments_completed' => (int) $counts->completed,
            'assignments_overdue' => $this->queries->assignments($user, $f)->overdue($today)->count(),
        ];
    }

    /**
     * Muddat monitoringi: faol topshiriqlar (o‘z vaqtida / muddati yaqin / kechikkan),
     * yakunlanganlar (o‘z vaqtida / kechikib) va eng ko‘p kechikkan 10 ta topshiriq.
     */
    private function deadlines(User $user, ReportFilters $f, string $today): array
    {
        $warn = max(0, (int) $this->settings->get('procurement.deadline_warning_days', 2));
        $soon = CarbonImmutable::parse($today)->addDays($warn)->toDateString();

        $active = $this->queries->assignments($user, $f)->active()->count();
        $overdue = $this->queries->assignments($user, $f)->overdue($today)->count();
        $dueSoon = $this->queries->assignments($user, $f)->active()
            ->where(fn ($q) => $q->whereNull('procurement_assignments.due_date')->orWhere('procurement_assignments.due_date', '>=', $today))
            ->whereDoesntHave('stages', fn ($s) => $s->whereIn('status', self::OPEN_STAGES)->where('planned_end_date', '<', $today))
            ->where(fn ($q) => $q->where('procurement_assignments.due_date', '<=', $soon)
                ->orWhereHas('stages', fn ($s) => $s->whereIn('status', self::OPEN_STAGES)->where('planned_end_date', '<=', $soon)))
            ->count();

        $completedOnTime = 0;
        $completedLate = 0;
        $this->queries->assignments($user, $f)
            ->where('procurement_assignments.status', AssignmentStatus::Completed->value)
            ->select(['procurement_assignments.id', 'procurement_assignments.status', 'procurement_assignments.due_date', 'procurement_assignments.completed_at'])
            ->chunkById(500, function ($rows) use (&$completedOnTime, &$completedLate) {
                foreach ($rows as $a) {
                    $a->delayDays() > 0 ? $completedLate++ : $completedOnTime++;
                }
            }, 'procurement_assignments.id', 'id');

        $todayDate = CarbonImmutable::parse($today, config('app.display_timezone'));
        $overdueList = $this->queries->assignments($user, $f)->overdue($today)
            ->with([
                'request' => fn ($q) => $q->withTrashed()->select(['id', 'number', 'title', 'organization_id'])->with('organization:id,name'),
                'responsible:id,name',
                'stages' => fn ($q) => $q->whereIn('status', self::OPEN_STAGES)->where('planned_end_date', '<', $today)
                    ->select(['id', 'procurement_assignment_id', 'name', 'planned_end_date', 'status']),
            ])
            ->orderBy('procurement_assignments.due_date')->limit(200)->get()
            ->map(function (ProcurementAssignment $a) use ($todayDate) {
                $stageDelay = $a->stages->map(fn ($s) => (int) CarbonImmutable::parse($s->planned_end_date->toDateString(), $todayDate->timezone)->diffInDays($todayDate, false))->max() ?? 0;
                $late = $a->stages->sortBy('planned_end_date')->first();

                return [
                    'id' => $a->id,
                    'number' => $a->number,
                    'request_number' => $a->request?->number,
                    'title' => $a->request?->title,
                    'organization' => $a->request?->organization?->name,
                    'responsible' => $a->responsible?->name,
                    'due_date' => $a->due_date?->toDateString(),
                    'overdue_stage' => $late?->name,
                    'delay_days' => max($a->delayDays($todayDate), $stageDelay),
                ];
            })
            ->sortByDesc('delay_days')->take(10)->values()->all();

        return [
            'warning_days' => $warn,
            'buckets' => [
                ['key' => 'on_time', 'count' => max(0, $active - $overdue - $dueSoon)],
                ['key' => 'due_soon', 'count' => $dueSoon],
                ['key' => 'overdue', 'count' => $overdue],
                ['key' => 'completed_on_time', 'count' => $completedOnTime],
                ['key' => 'completed_late', 'count' => $completedLate],
            ],
            'overdue' => $overdueList,
        ];
    }

    private function stockKpi(User $user, ReportFilters $f): array
    {
        $row = $this->queries->stockBalances($user, $f)
            ->where('stock_balances.quantity', '>', 0)
            ->selectRaw('COUNT(*) as positions, COUNT(DISTINCT stock_balances.warehouse_id) as warehouses')
            ->selectRaw('COALESCE(SUM(stock_balances.quantity * stock_balances.last_unit_price), 0) as value')
            ->selectRaw('SUM(CASE WHEN stock_balances.last_unit_price IS NULL THEN 1 ELSE 0 END) as unpriced')
            ->toBase()->first();

        return [
            'stock_positions' => (int) $row->positions,
            'stock_warehouses' => (int) $row->warehouses,
            'stock_value' => Money::normalize((string) $row->value),
            'stock_unpriced' => (int) $row->unpriced,
        ];
    }

    /** Summa uchun so‘rov qatorlari: status filtri bo‘lmasa, rad etilgan/bekor qilinganlar chiqariladi. */
    private function amountItems(User $user, ReportFilters $f)
    {
        return $this->queries->requestItems($user, $f)
            ->when(! $f->statuses, fn ($q) => $q->whereNotIn('purchase_requests.status', self::AMOUNT_EXCLUDED));
    }

    private function placeholders(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }
}
