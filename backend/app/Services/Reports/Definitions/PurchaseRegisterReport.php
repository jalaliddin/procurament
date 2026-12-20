<?php

namespace App\Services\Reports\Definitions;

use App\Models\PurchaseRequest;
use App\Models\RequestStatus;
use App\Models\User;
use App\Services\Reports\Report;
use App\Services\Reports\ReportFilters;

/** 4. Xarid so‘rovlari reyestri. */
class PurchaseRegisterReport extends Report
{
    public function key(): string
    {
        return 'purchase-register';
    }

    public function title(): string
    {
        return 'Xarid so‘rovlari reyestri';
    }

    public function description(): string
    {
        return 'Barcha xarid so‘rovlari (qoralamalardan tashqari): summa, holat va SSC topshirig‘i.';
    }

    public function permissions(): array
    {
        return ['purchase_requests.view'];
    }

    public function filters(): array
    {
        return ['year', 'date_range', 'organization', 'department', 'category', 'status'];
    }

    public function columns(): array
    {
        return [
            'number' => ['label' => 'Raqami', 'type' => 'text', 'width' => 16, 'link' => 'url'],
            'request_date' => ['label' => 'Sana', 'type' => 'date', 'width' => 11],
            'organization' => ['label' => 'Tashkilot', 'type' => 'text', 'width' => 22],
            'department' => ['label' => 'Bo‘lim', 'type' => 'text', 'width' => 20],
            'requester' => ['label' => 'Tashabbuskor', 'type' => 'text', 'width' => 20],
            'title' => ['label' => 'Nomi', 'type' => 'text', 'width' => 30],
            'status' => ['label' => 'Holati', 'type' => 'badge', 'width' => 18],
            'total_amount' => ['label' => 'So‘ralgan summa', 'type' => 'money', 'width' => 16, 'sum' => true],
            'purchase_amount' => ['label' => 'Xarid summasi', 'type' => 'money', 'width' => 16, 'sum' => true],
            'needed_by' => ['label' => 'Kerak bo‘lgan sana', 'type' => 'date', 'width' => 11],
            'assignment' => ['label' => 'SSC topshirig‘i', 'type' => 'text', 'width' => 15],
            'completed_at' => ['label' => 'Yakunlangan', 'type' => 'datetime', 'width' => 15],
        ];
    }

    public function rows(User $user, ReportFilters $f): iterable
    {
        $statuses = RequestStatus::map();
        $query = $this->queries->requests($user, $f)
            ->with(['organization:id,name', 'department:id,name', 'requester:id,name', 'assignment:id,purchase_request_id,number'])
            ->orderBy('purchase_requests.request_date')->orderBy('purchase_requests.id');

        foreach ($query->lazy(500) as $r) {
            /** @var PurchaseRequest $r */
            $status = $statuses[$r->status->value] ?? ['name' => $r->status->value, 'color' => 'gray'];
            yield [
                'number' => $r->number,
                'url' => "/purchase-requests/{$r->id}",
                'request_date' => $r->request_date?->toDateString(),
                'organization' => $r->organization?->name,
                'department' => $r->department?->name,
                'requester' => $r->requester?->name,
                'title' => $r->title,
                'status' => self::badge($status['name'], $status['color']),
                'total_amount' => (string) $r->total_amount,
                'purchase_amount' => $r->purchase_amount !== null ? (string) $r->purchase_amount : null,
                'needed_by' => $r->needed_by?->toDateString(),
                'assignment' => $r->assignment?->number,
                'completed_at' => $r->completed_at?->toIso8601ZuluString(),
            ];
        }
    }
}
