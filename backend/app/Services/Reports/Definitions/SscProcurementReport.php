<?php

namespace App\Services\Reports\Definitions;

use App\Enums\StageStatus;
use App\Models\ProcurementAssignment;
use App\Models\ProcurementStage;
use App\Models\User;
use App\Services\Reports\Report;
use App\Services\Reports\ReportFilters;
use Carbon\CarbonImmutable;

/** 6. SSC xarid jarayonlari hisoboti. */
class SscProcurementReport extends Report
{
    private const DONE = [StageStatus::Completed->value, StageStatus::Skipped->value];

    public function key(): string
    {
        return 'ssc-procurement';
    }

    public function title(): string
    {
        return 'SSC xarid jarayonlari hisoboti';
    }

    public function description(): string
    {
        return 'SSC topshiriqlari: mas’ul, muddatlar, bosqichlar bajarilishi va kechikish.';
    }

    public function permissions(): array
    {
        return ['procurement.view'];
    }

    public function filters(): array
    {
        return ['year', 'date_range', 'organization', 'department', 'category', 'ssc_organization', 'assignment_status'];
    }

    public function columns(): array
    {
        return [
            'number' => ['label' => 'Topshiriq', 'type' => 'text', 'width' => 15, 'link' => 'url'],
            'request_number' => ['label' => 'So‘rov', 'type' => 'text', 'width' => 16],
            'title' => ['label' => 'Nomi', 'type' => 'text', 'width' => 28],
            'organization' => ['label' => 'Tashkilot', 'type' => 'text', 'width' => 20],
            'ssc' => ['label' => 'SSC', 'type' => 'text', 'width' => 18],
            'responsible' => ['label' => 'Mas’ul', 'type' => 'text', 'width' => 20],
            'status' => ['label' => 'Holati', 'type' => 'badge', 'width' => 15],
            'letter_date' => ['label' => 'Xat sanasi', 'type' => 'date', 'width' => 11],
            'due_date' => ['label' => 'Muddat', 'type' => 'date', 'width' => 11],
            'completed_at' => ['label' => 'Yakunlangan', 'type' => 'datetime', 'width' => 15],
            'progress' => ['label' => 'Bosqichlar', 'type' => 'text', 'width' => 10],
            'current_stage' => ['label' => 'Joriy bosqich', 'type' => 'text', 'width' => 24],
            'delay_days' => ['label' => 'Kechikish, kun', 'type' => 'int', 'width' => 10],
            'total_amount' => ['label' => 'Summa', 'type' => 'money', 'width' => 16, 'sum' => true],
        ];
    }

    public function rows(User $user, ReportFilters $f): iterable
    {
        $today = CarbonImmutable::now(config('app.display_timezone'));
        $query = $this->queries->assignments($user, $f)
            ->with([
                'request' => fn ($q) => $q->withTrashed()->select(['id', 'number', 'title', 'organization_id'])->with('organization:id,name'),
                'sscOrganization:id,name', 'responsible:id,name',
            ])
            ->withCount(['stages as stages_total', 'stages as stages_done' => fn ($q) => $q->whereIn('status', self::DONE)])
            ->addSelect(['current_stage' => ProcurementStage::query()->select('name')
                ->whereColumn('procurement_stages.procurement_assignment_id', 'procurement_assignments.id')
                ->whereNotIn('status', self::DONE)->orderBy('sort_order')->orderBy('id')->limit(1)])
            ->orderBy('procurement_assignments.id');

        foreach ($query->lazyById(500, 'procurement_assignments.id', 'id') as $a) {
            /** @var ProcurementAssignment $a */
            yield [
                'number' => $a->number,
                'url' => "/procurement/{$a->id}",
                'request_number' => $a->request?->number,
                'title' => $a->request?->title,
                'organization' => $a->request?->organization?->name,
                'ssc' => $a->sscOrganization?->name,
                'responsible' => $a->responsible?->name,
                'status' => self::badge($a->status->label(), $a->status->color()),
                'letter_date' => $a->letter_date?->toDateString(),
                'due_date' => $a->due_date?->toDateString(),
                'completed_at' => $a->completed_at?->toIso8601ZuluString(),
                'progress' => $a->stages_total ? "{$a->stages_done}/{$a->stages_total}" : '—',
                'current_stage' => $a->current_stage,
                'delay_days' => $a->delayDays($today) ?: null,
                'total_amount' => $a->total_amount !== null ? (string) $a->total_amount : null,
            ];
        }
    }
}
