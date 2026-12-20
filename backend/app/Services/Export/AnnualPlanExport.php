<?php

namespace App\Services\Export;

use App\Enums\ItemType;
use App\Models\AnnualPlan;
use App\Models\AnnualPlanItem;
use App\Support\Excel\PlanForm;
use App\Support\Excel\Xlsx;
use App\Support\Money;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Talabnoma eksporti bo‘limlarning o‘z shaklida: TMB — «Годовые МТР заявки», ish va xizmatlar — «Годовые заявки по Услугам».
 * Ustunlar shablon bilan bir xil, shuning uchun faylni qayta import qilish mumkin.
 */
class AnnualPlanExport
{
    public function download(AnnualPlan $plan, string $variant = PlanForm::MTR): StreamedResponse
    {
        $plan->loadMissing(['organization', 'department', 'approver']);
        $services = $variant === PlanForm::SERVICES;
        $types = $services ? [ItemType::Service->value, ItemType::Work->value] : [ItemType::Goods->value];

        $items = AnnualPlanItem::query()->where('annual_plan_id', $plan->id)->whereIn('type', $types)
            ->with(['catalogItem:id,code', 'unit:id,name,short_name'])
            ->orderBy('line_no')->orderBy('id')->get();

        [$spreadsheet, $sheet] = Xlsx::create(PlanForm::sheetTitle($variant));
        $layout = PlanForm::header($sheet, $variant, $this->extraColumns($items, $services));

        $row = 3;
        foreach ($items->values() as $index => $item) {
            $row++;
            $values = ['no' => $index + 1] + $this->common($plan) + ($services ? $this->serviceValues($item) : $this->goodsValues($item)) + [
                'catalog_code' => $item->catalogItem?->code,
                'expected_month' => $item->expected_month,
            ];
            foreach ($layout['columns'] as $key => $column) {
                Xlsx::write($sheet, $column['letter'].$row, $values[$key] ?? null, $column['format']);
            }
        }
        if ($row > 3) {
            $sheet->getStyle("A4:{$layout['last']}{$row}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        }

        $this->infoSheet($spreadsheet->createSheet(), $plan, $items, $services);

        $suffix = $services ? 'xizmatlar' : 'mtr';

        return Xlsx::download($spreadsheet, "talabnoma-{$plan->year}-{$suffix}-{$plan->id}.xlsx");
    }

    /** Shaklda yo‘q, lekin bandlarda to‘ldirilgan maydonlar — o‘ng tomonda (import ularni ham taniydi). */
    private function extraColumns(Collection $items, bool $services): array
    {
        $has = fn (string $field) => $items->contains(fn (AnnualPlanItem $i) => filled($i->{$field}));

        return array_values(array_filter([
            $has('catalog_item_id') ? ['catalog_code', 'Код', 14] : null,
            $services && $has('specifications') ? ['specifications', 'Технические данные', 36] : null,
            ! $services && $has('justification') ? ['justification', 'Обоснование', 30] : null,
            $has('expected_month') ? ['expected_month', 'Ожидаемый месяц', 10, 'int'] : null,
        ]));
    }

    private function common(AnnualPlan $plan): array
    {
        return [
            'organization' => $plan->organization?->name,
            'department' => $plan->department?->name,
            'currency' => PlanForm::CURRENCY_LABELS[$plan->currency] ?? $plan->currency,
            'request_type' => PlanForm::REQUEST_TYPE,
            'year' => $plan->year,
        ];
    }

    private function goodsValues(AnnualPlanItem $item): array
    {
        $values = [
            'name' => $item->name,
            'specifications' => $item->specifications,
            'unit' => $item->unit?->short_name ?: $item->unit?->name,
            'quantity' => (string) $item->quantity,
            'executed_quantity' => (string) $item->executed_before_quantity,
            'unit_price' => (string) $item->unit_price,
            'object_name' => $item->object_name,
            'note' => $item->note,
            'contract_number' => $item->contract_number,
            'justification' => $item->justification,
        ];
        foreach ([1, 2, 3, 4] as $q) {
            $quantity = $item->{"q{$q}_quantity"};
            if ($quantity !== null) {
                $values["q{$q}_quantity"] = (string) $quantity;
                $values["q{$q}_amount"] = Money::multiply((string) $quantity, (string) $item->unit_price);
            }
        }

        return $values;
    }

    /** Xizmat shaklida miqdor yo‘q: «Ориентировочная стоимость» = band summasi, usul ustunida ham shu summa. */
    private function serviceValues(AnnualPlanItem $item): array
    {
        $values = [
            'name' => $item->name,
            'specifications' => $item->specifications,
            'estimated_cost' => (string) $item->total_amount,
            'executed_cost' => (string) $item->executed_before_amount,
            'object_name' => $item->object_name,
            'justification' => $item->justification,
            'note' => $item->note,
            'contract_number' => $item->contract_number,
        ];
        if ($item->execution_method) {
            $values['execution_'.$item->execution_method->value] = (string) $item->total_amount;
        }

        return $values;
    }

    private function infoSheet(Worksheet $sheet, AnnualPlan $plan, Collection $items, bool $services): void
    {
        $sheet->setTitle('Ma’lumot');
        $other = AnnualPlanItem::query()->where('annual_plan_id', $plan->id)->count() - $items->count();
        $sum = fn (string $field) => Money::add('0', ...$items->map(fn (AnnualPlanItem $i) => (string) $i->{$field})->all());
        $lines = array_filter([
            [__('Tashkilot'), $plan->organization?->name],
            [__('Bo‘lim'), $plan->department?->name],
            [__('Yil'), $plan->year, 'int'],
            [__('Holati'), $plan->status->label()],
            [__('Tasdiqlangan versiya'), $plan->version ?: '—'],
            [__('Valyuta'), $plan->currency],
            [$services ? __('Shu fayldagi ish va xizmatlar') : __('Shu fayldagi TMB bandlari'), $items->count(), 'int'],
            [__('Shu fayl bo‘yicha summa'), $sum('total_amount'), 'money'],
            [__('Shundan tizimdan oldin bajarilgan'), $sum('executed_before_amount'), 'money'],
            [__('Talabnoma jami summasi (barcha bandlar)'), (string) $plan->total_amount, 'money'],
            [__('Tasdiqlangan jami summa'), $plan->approved_total_amount !== null ? (string) $plan->approved_total_amount : '—', 'money'],
            $other > 0 ? [__('Boshqa shakldagi bandlar'), __(':n ta — «:form» eksportida', ['n' => $other, 'form' => $services ? __('TMB shakli') : __('Xizmatlar shakli')])] : null,
            [__('Eksport sanasi'), now()->timezone(config('app.display_timezone'))->format('d.m.Y H:i')],
        ]);

        $start = Xlsx::titleRows($sheet, [$plan->title]);
        $row = Xlsx::table($sheet, $start, [['label' => __('Ko‘rsatkich'), 'width' => 38], ['label' => __('Qiymat'), 'width' => 44]], []);
        foreach ($lines as $line) {
            $row++;
            Xlsx::write($sheet, "A{$row}", $line[0]);
            Xlsx::write($sheet, "B{$row}", $line[1], $line[2] ?? null);
        }
        $sheet->getStyle("A{$start}:B{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('C9CED6');
        $sheet->getStyle('B'.($start + 1).":B{$row}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
    }
}
