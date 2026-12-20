<?php

namespace App\Services\Reports\Definitions;

use App\Enums\AssignmentStatus;
use App\Enums\StageStatus;
use App\Models\ProcurementAssignment;
use App\Models\User;
use App\Services\Reports\Report;
use App\Services\Reports\ReportFilters;
use Carbon\CarbonImmutable;

/** 7. Muddati kechikkan xaridlar: faol kechikayotganlar va kechikib yakunlanganlar. */
class OverdueReport extends Report
{
    private const OPEN = [StageStatus::Pending->value, StageStatus::InProgress->value];

    public function key(): string
    {
        return 'overdue';
    }

    public function title(): string
    {
        return 'Muddati kechikkan xaridlar';
    }

    public function description(): string
    {
        return 'Muddati yoki bosqich reja sanasi o‘tgan faol topshiriqlar hamda kechikib yakunlangan xaridlar.';
    }

    public function permissions(): array
    {
        return ['procurement.view'];
    }

    public function filters(): array
    {
        return ['year', 'date_range', 'organization', 'department', 'ssc_organization'];
    }

    public function columns(): array
    {
        return [
            'number' => ['label' => 'Topshiriq', 'type' => 'text', 'width' => 15, 'link' => 'url'],
            'request_number' => ['label' => 'So‘rov', 'type' => 'text', 'width' => 16],
            'title' => ['label' => 'Nomi', 'type' => 'text', 'width' => 28],
            'organization' => ['label' => 'Tashkilot', 'type' => 'text', 'width' => 20],
            'responsible' => ['label' => 'Mas’ul', 'type' => 'text', 'width' => 20],
            'state' => ['label' => 'Holati', 'type' => 'badge', 'width' => 20],
            'due_date' => ['label' => 'Muddat', 'type' => 'date', 'width' => 11],
            'overdue_stage' => ['label' => 'Kechikkan bosqich', 'type' => 'text', 'width' => 24],
            'stage_planned' => ['label' => 'Bosqich reja sanasi', 'type' => 'date', 'width' => 11],
            'completed_at' => ['label' => 'Yakunlangan', 'type' => 'datetime', 'width' => 15],
            'delay_days' => ['label' => 'Kechikish, kun', 'type' => 'int', 'width' => 10],
            'total_amount' => ['label' => 'Summa', 'type' => 'money', 'width' => 16, 'sum' => true],
        ];
    }

    public function rows(User $user, ReportFilters $f): iterable
    {
        $tz = config('app.display_timezone');
        $today = CarbonImmutable::now($tz)->startOfDay();
        $todayStr = $today->toDateString();
        $with = [
            'request' => fn ($q) => $q->withTrashed()->select(['id', 'number', 'title', 'organization_id'])->with('organization:id,name'),
            'responsible:id,name',
        ];

        $rows = [];
        $active = $this->queries->assignments($user, $f)->overdue($todayStr)
            ->with($with + ['stages' => fn ($q) => $q->whereIn('status', self::OPEN)->where('planned_end_date', '<', $todayStr)->orderBy('planned_end_date')])
            ->get();
        foreach ($active as $a) {
            /** @var ProcurementAssignment $a */
            $stage = $a->stages->first();
            $stageDelay = $stage ? (int) CarbonImmutable::parse($stage->planned_end_date->toDateString(), $tz)->diffInDays($today, false) : 0;
            $rows[] = $this->row($a, self::badge('Kechikmoqda', 'red'), max($a->delayDays($today), $stageDelay), $stage?->name, $stage?->planned_end_date?->toDateString());
        }

        $completed = $this->queries->assignments($user, $f)
            ->where('procurement_assignments.status', AssignmentStatus::Completed->value)
            ->whereNotNull('procurement_assignments.due_date')
            ->with($with)->get();
        foreach ($completed as $a) {
            $delay = $a->delayDays();
            if ($delay > 0) {
                $rows[] = $this->row($a, self::badge('Kechikib yakunlangan', 'orange'), $delay, null, null);
            }
        }

        usort($rows, fn ($x, $y) => $y['delay_days'] <=> $x['delay_days'] ?: strcmp((string) $x['number'], (string) $y['number']));

        return $rows;
    }

    private function row(ProcurementAssignment $a, array $state, int $delay, ?string $stage, ?string $stagePlanned): array
    {
        return [
            'number' => $a->number,
            'url' => "/procurement/{$a->id}",
            'request_number' => $a->request?->number,
            'title' => $a->request?->title,
            'organization' => $a->request?->organization?->name,
            'responsible' => $a->responsible?->name,
            'state' => $state,
            'due_date' => $a->due_date?->toDateString(),
            'overdue_stage' => $stage,
            'stage_planned' => $stagePlanned,
            'completed_at' => $a->completed_at?->toIso8601ZuluString(),
            'delay_days' => $delay,
            'total_amount' => $a->total_amount !== null ? (string) $a->total_amount : null,
        ];
    }
}
