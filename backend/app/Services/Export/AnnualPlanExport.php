<?php

namespace App\Services\Export;

use App\Models\AnnualPlan;
use App\Models\AnnualPlanItem;
use App\Support\Excel\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnnualPlanExport
{
    public function download(AnnualPlan $plan): StreamedResponse
    {
        $plan->loadMissing(['organization', 'department', 'approver']);
        [$spreadsheet, $sheet] = Xlsx::create('Talabnoma');

        $row = Xlsx::titleRows($sheet, [
            $plan->title,
            __('Tashkilot: :v', ['v' => $plan->organization?->name]),
            __('Bo‘lim: :v', ['v' => $plan->department?->name]),
            __('Yil: :year · Holati: :status · Tasdiqlangan versiya: :ver', ['year' => $plan->year, 'status' => $plan->status->label(), 'ver' => $plan->version ?: '—']),
            __('Eksport sanasi: :date', ['date' => now()->timezone(config('app.display_timezone'))->format('d.m.Y H:i')]),
        ]);

        $columns = [
            ['label' => '№', 'format' => 'int', 'width' => 6],
            ['label' => 'Katalog kodi', 'width' => 14],
            ['label' => 'Nomi', 'width' => 40],
            ['label' => 'Turi', 'width' => 9],
            ['label' => 'Kategoriya', 'width' => 20],
            ['label' => 'O‘lchov birligi', 'width' => 12],
            ['label' => 'Texnik xususiyatlar', 'width' => 36],
            ['label' => 'Miqdor', 'format' => 'qty', 'width' => 12],
            ['label' => 'Narx', 'format' => 'money', 'width' => 16],
            ['label' => 'Summa', 'format' => 'money', 'width' => 18],
            ['label' => 'Kutilayotgan oy', 'format' => 'int', 'width' => 10],
            ['label' => 'Asoslash', 'width' => 30],
            ['label' => 'Tasdiqlangan miqdor', 'format' => 'qty', 'width' => 14],
            ['label' => 'Tasdiqlangan summa', 'format' => 'money', 'width' => 18],
        ];

        $items = AnnualPlanItem::query()->where('annual_plan_id', $plan->id)
            ->with(['catalogItem:id,code', 'category:id,name', 'unit:id,name,short_name'])
            ->orderBy('line_no')->orderBy('id')->lazy(500)
            ->map(fn (AnnualPlanItem $i) => [
                $i->line_no, $i->catalogItem?->code, $i->name, $i->type->label(), $i->category?->name,
                $i->unit?->short_name ?: $i->unit?->name, $i->specifications, (string) $i->quantity, (string) $i->unit_price,
                (string) $i->total_amount, $i->expected_month, $i->justification,
                $i->approved_quantity !== null ? (string) $i->approved_quantity : null,
                $i->approved_amount !== null ? (string) $i->approved_amount : null,
            ]);

        $last = Xlsx::table($sheet, $row, $columns, $items);
        $totalRow = $last + 1;
        $sheet->setCellValue("C{$totalRow}", __('JAMI'));
        Xlsx::write($sheet, "J{$totalRow}", (string) $plan->total_amount, 'money');
        if ($plan->approved_total_amount !== null) {
            Xlsx::write($sheet, "N{$totalRow}", (string) $plan->approved_total_amount, 'money');
        }
        $sheet->getStyle("A{$totalRow}:N{$totalRow}")->getFont()->setBold(true);
        $sheet->freezePane('A'.($row + 1));

        return Xlsx::download($spreadsheet, "talabnoma-{$plan->year}-{$plan->id}.xlsx");
    }
}
