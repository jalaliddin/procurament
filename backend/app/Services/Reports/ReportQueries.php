<?php

namespace App\Services\Reports;

use App\Enums\PurchaseRequestStatus;
use App\Models\AnnualPlan;
use App\Models\AnnualPlanItem;
use App\Models\ProcurementAssignment;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Ko‘rish doirasi (DataScope / visibleTo) majburiy qo‘llangan bazaviy so‘rovlar.
 * Dashboard va hisobotlar ma’lumotni faqat shu yerdan oladi — scope’ni chetlab o‘tish yo‘q.
 */
class ReportQueries
{
    /** Yillik talabnomalar (yil, tashkilot, bo‘lim, kategoriya bo‘yicha). */
    public function plans(User $user, ReportFilters $f): Builder
    {
        return AnnualPlan::query()->visibleTo($user)
            ->when($f->year, fn ($q, $y) => $q->where('annual_plans.year', $y))
            ->when($f->organizationIds(), fn ($q, $ids) => $q->whereIn('annual_plans.organization_id', $ids))
            ->when($f->departmentId, fn ($q, $id) => $q->where('annual_plans.department_id', $id))
            ->when($f->categoryIds(), fn ($q, $ids) => $q->whereHas('items', fn ($i) => $i->whereIn('category_id', $ids)));
    }

    /** Talabnoma qatorlari (annual_plans bilan join qilingan; kategoriya filtri qatorga qo‘llanadi). */
    public function planItems(User $user, ReportFilters $f): Builder
    {
        $plans = $this->plans($user, new ReportFilters(year: $f->year, organizationId: $f->organizationId, departmentId: $f->departmentId));

        return AnnualPlanItem::query()
            ->join('annual_plans', 'annual_plans.id', '=', 'annual_plan_items.annual_plan_id')
            ->whereIn('annual_plans.id', $plans->select('annual_plans.id'))
            ->when($f->categoryIds(), fn ($q, $ids) => $q->whereIn('annual_plan_items.category_id', $ids));
    }

    /** Xarid so‘rovlari (qoralamalar statistikaga kirmaydi). */
    public function requests(User $user, ReportFilters $f): Builder
    {
        return PurchaseRequest::query()->visibleTo($user)
            ->where('purchase_requests.status', '!=', PurchaseRequestStatus::Draft->value)
            ->when($f->year, fn ($q, $y) => $q->whereBetween('purchase_requests.request_date', ["{$y}-01-01", "{$y}-12-31"]))
            ->when($f->dateFrom, fn ($q, $d) => $q->where('purchase_requests.request_date', '>=', $d))
            ->when($f->dateTo, fn ($q, $d) => $q->where('purchase_requests.request_date', '<=', $d))
            ->when($f->organizationIds(), fn ($q, $ids) => $q->whereIn('purchase_requests.organization_id', $ids))
            ->when($f->departmentId, fn ($q, $id) => $q->where('purchase_requests.department_id', $id))
            ->when($f->statuses, fn ($q, $s) => $q->whereIn('purchase_requests.status', $s))
            ->when($f->categoryIds(), fn ($q, $ids) => $q->whereHas('items', fn ($i) => $this->itemCategory($i, $ids)));
    }

    /**
     * So‘rov qatorlari (purchase_requests bilan join). Kategoriya filtri qatorga qo‘llanadi,
     * shuning uchun summalar faqat tanlangan kategoriya bo‘yicha hisoblanadi.
     */
    public function requestItems(User $user, ReportFilters $f): Builder
    {
        $requests = $this->requests($user, new ReportFilters(
            year: $f->year, organizationId: $f->organizationId, departmentId: $f->departmentId,
            statuses: $f->statuses, dateFrom: $f->dateFrom, dateTo: $f->dateTo,
        ));

        return PurchaseRequestItem::query()
            ->join('purchase_requests', 'purchase_requests.id', '=', 'purchase_request_items.purchase_request_id')
            ->whereIn('purchase_requests.id', $requests->select('purchase_requests.id'))
            ->when($f->categoryIds(), fn ($q, $ids) => $this->itemCategory($q, $ids));
    }

    /** SSC topshiriqlari — filtrlar so‘rovga qo‘llanadi (yil — so‘rov sanasi bo‘yicha). */
    public function assignments(User $user, ReportFilters $f): Builder
    {
        $hasRequestFilter = $f->year || $f->dateFrom || $f->dateTo || $f->organizationId || $f->departmentId || $f->statuses || $f->categoryId;

        return ProcurementAssignment::query()->visibleTo($user)
            ->when($f->sscOrganizationId, fn ($q, $id) => $q->where('procurement_assignments.ssc_organization_id', $id))
            ->when($f->assignmentStatuses, fn ($q, $s) => $q->whereIn('procurement_assignments.status', $s))
            ->when($hasRequestFilter, fn ($q) => $q->whereHas('request', fn ($r) => $r
                ->when($f->year, fn ($x, $y) => $x->whereBetween('request_date', ["{$y}-01-01", "{$y}-12-31"]))
                ->when($f->dateFrom, fn ($x, $d) => $x->where('request_date', '>=', $d))
                ->when($f->dateTo, fn ($x, $d) => $x->where('request_date', '<=', $d))
                ->when($f->organizationIds(), fn ($x, $ids) => $x->whereIn('organization_id', $ids))
                ->when($f->departmentId, fn ($x, $id) => $x->where('department_id', $id))
                ->when($f->statuses, fn ($x, $s) => $x->whereIn('status', $s))
                ->when($f->categoryIds(), fn ($x, $ids) => $x->whereHas('items', fn ($i) => $this->itemCategory($i, $ids)))));
    }

    /** Ombor qoldiqlari — faqat ko‘rish doirasidagi omborlar. */
    public function stockBalances(User $user, ReportFilters $f): Builder
    {
        return StockBalance::query()
            ->whereHas('warehouse', fn ($w) => $w->visibleTo($user)
                ->when($f->organizationIds(), fn ($q, $ids) => $q->whereIn('organization_id', $ids)))
            ->when($f->warehouseId, fn ($q, $id) => $q->where('stock_balances.warehouse_id', $id))
            ->when($f->categoryIds(), fn ($q, $ids) => $q->whereHas('catalogItem', fn ($c) => $c->whereIn('category_id', $ids)));
    }

    public function stockMovements(User $user, ReportFilters $f): Builder
    {
        $tz = config('app.display_timezone');

        return StockMovement::query()
            ->whereHas('warehouse', fn ($w) => $w->visibleTo($user)
                ->when($f->organizationIds(), fn ($q, $ids) => $q->whereIn('organization_id', $ids)))
            ->when($f->warehouseId, fn ($q, $id) => $q->where('stock_movements.warehouse_id', $id))
            ->when($f->categoryIds(), fn ($q, $ids) => $q->whereHas('catalogItem', fn ($c) => $c->whereIn('category_id', $ids)))
            ->when($f->dateFrom, fn ($q, $d) => $q->where('stock_movements.created_at', '>=', Carbon::parse($d, $tz)->startOfDay()->utc()))
            ->when($f->dateTo, fn ($q, $d) => $q->where('stock_movements.created_at', '<', Carbon::parse($d, $tz)->addDay()->startOfDay()->utc()))
            ->when($f->year && ! $f->dateFrom && ! $f->dateTo, fn ($q) => $q
                ->where('stock_movements.created_at', '>=', Carbon::create($f->year, 1, 1, 0, 0, 0, $tz)->utc())
                ->where('stock_movements.created_at', '<', Carbon::create($f->year + 1, 1, 1, 0, 0, 0, $tz)->utc()));
    }

    /** So‘rov qatorining kategoriyasi: katalog TMB kategoriyasi yoki talabnoma qatori kategoriyasi. */
    private function itemCategory($query, array $categoryIds)
    {
        return $query->where(fn ($w) => $w
            ->whereHas('catalogItem', fn ($c) => $c->whereIn('category_id', $categoryIds))
            ->orWhereHas('planItem', fn ($p) => $p->whereIn('category_id', $categoryIds)));
    }
}
