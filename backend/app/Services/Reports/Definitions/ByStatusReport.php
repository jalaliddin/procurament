<?php

namespace App\Services\Reports\Definitions;

use App\Models\RequestStatus;
use App\Models\User;
use App\Services\Reports\Report;
use App\Services\Reports\ReportFilters;
use App\Support\Money;

/** 5. Statuslar kesimida xaridlar. */
class ByStatusReport extends Report
{
    public function key(): string
    {
        return 'by-status';
    }

    public function title(): string
    {
        return 'Statuslar kesimida xaridlar';
    }

    public function description(): string
    {
        return 'Xarid so‘rovlari soni va summasi holatlar bo‘yicha.';
    }

    public function permissions(): array
    {
        return ['purchase_requests.view'];
    }

    public function filters(): array
    {
        return ['year', 'date_range', 'organization', 'department', 'category'];
    }

    public function columns(): array
    {
        return [
            'status' => ['label' => 'Holati', 'type' => 'badge', 'width' => 28],
            'count' => ['label' => 'So‘rovlar soni', 'type' => 'int', 'width' => 14, 'sum' => true],
            'share' => ['label' => 'Ulushi, %', 'type' => 'percent', 'width' => 12],
            'total_amount' => ['label' => 'So‘ralgan summa', 'type' => 'money', 'width' => 18, 'sum' => true],
            'purchase_amount' => ['label' => 'Xarid summasi', 'type' => 'money', 'width' => 18, 'sum' => true],
        ];
    }

    public function rows(User $user, ReportFilters $f): iterable
    {
        $stats = $this->queries->requests($user, $f)
            ->selectRaw('purchase_requests.status as s, COUNT(*) as cnt, SUM(purchase_requests.total_amount) as total, SUM(COALESCE(purchase_requests.purchase_amount, 0)) as purchase')
            ->groupBy('purchase_requests.status')->toBase()->get()->keyBy('s');
        $all = (string) $stats->sum('cnt');

        $rows = [];
        foreach (RequestStatus::map() as $code => $meta) {
            if (! isset($stats[$code])) {
                continue;
            }
            $s = $stats[$code];
            $rows[] = [
                'status' => self::badge($meta['name'], $meta['color']),
                'count' => (int) $s->cnt,
                'share' => self::percent((string) $s->cnt, $all),
                'total_amount' => Money::normalize((string) $s->total),
                'purchase_amount' => Money::normalize((string) $s->purchase),
            ];
        }

        return $rows;
    }

    public function finalizeTotals(array $totals): array
    {
        $totals['share'] = ($totals['count'] ?? 0) > 0 ? '100.0' : null;

        return $totals;
    }
}
