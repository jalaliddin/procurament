<?php

namespace App\Support\Excel;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Bo‘limlarning yillik talabnoma shakllari: «Годовые МТР заявки» va «Годовые заявки по Услугам».
 * Shablon ham, eksport ham sarlavhani shu yerdan oladi — import aynan shu ustunlarni taniydi.
 */
final class PlanForm
{
    public const MTR = 'mtr';

    public const SERVICES = 'services';

    public const VARIANTS = [self::MTR, self::SERVICES];

    /** Faylda «Тип заявки» ustuni uchun qiymat (bo‘limlar shakllarida shunday). */
    public const REQUEST_TYPE = 'Годовой';

    /** Tizim valyutasi → shakldagi yozuv (import buni yana tizim kodiga aylantiradi). */
    public const CURRENCY_LABELS = ['UZS' => 'сум', 'USD' => 'доллар', 'EUR' => 'евро', 'RUB' => 'рубль'];

    public static function title(string $variant): string
    {
        return $variant === self::SERVICES ? 'Годовые заявки по Услугам' : 'Годовые МТР заявки';
    }

    public static function sheetTitle(string $variant): string
    {
        return $variant === self::SERVICES ? 'Услуги' : 'МТР';
    }

    /**
     * Ustunlar: [kalit, sarlavha, kenglik, format, pastki ustunlar].
     * Pastki ustunlari bor guruhning kaliti null; pastki ustun: [kalit, sarlavha, format].
     */
    private static function definition(string $variant): array
    {
        if ($variant === self::SERVICES) {
            return [
                ['no', '№', 5, 'int'], ['organization', 'Подразделение', 18], ['department', 'Департамент', 18],
                ['name', 'Наименование работ, услуг (кроме СМР)', 40], ['currency', 'Вид валюты', 9],
                ['estimated_cost', 'Ориентировочная стоимость работ, услуг', 18, 'money'],
                ['executed_cost', 'Исполненная стоимость работ, услуг', 18, 'money'],
                [null, 'Возможность проведения работ, услуг', 18, 'money', [
                    ['execution_own', 'Собственными силами', 'money'],
                    ['execution_local', 'Местными подрядчиками', 'money'],
                    ['execution_foreign', 'Привлечение иностранных компаний', 'money'],
                ]],
                ['object_name', 'Объект', 28], ['justification', 'Обоснование', 28], ['note', 'Примечание', 20],
                ['request_number', 'Номер заявки', 12], ['contract_number', 'Контракт номер', 18], ['request_type', 'Тип заявки', 11], ['year', 'Год', 8, 'int'],
            ];
        }

        $quarters = [];
        foreach ([1, 2, 3, 4] as $q) {
            $quarters[] = [null, "{$q}-квартал", 12, 'qty', [["q{$q}_quantity", 'Кол-во', 'qty'], ["q{$q}_amount", 'Сумма', 'money']]];
        }

        return [
            ['no', '№', 5, 'int'], ['organization', 'Подразделение', 18], ['department', 'Департамент', 18],
            ['name', 'Наименование МТР', 32], ['specifications', 'Технические данные', 40], ['unit', 'Ед. Изм.', 8],
            ['quantity', 'Заявленное Кол-во', 11, 'qty'], ['executed_quantity', 'Исполненное Кол-во', 11, 'qty'],
            ['currency', 'Вид валюты контракта', 9], ['unit_price', 'Цена за единицу', 16, 'money'],
            ...$quarters,
            ['object_name', 'На какой объект', 28], ['note', 'Примечание', 20], ['request_number', 'Номер заявки', 12],
            ['contract_number', 'Контракт номер', 18], ['request_type', 'Тип заявки', 11], ['year', 'Год', 8, 'int'],
        ];
    }

    /**
     * 1-qatorga shakl nomini, 2–3-qatorlarga sarlavhani yozadi (ma’lumot 4-qatordan).
     * $extra — shakldan keyin qo‘shiladigan oddiy ustunlar: [kalit, sarlavha, kenglik, format?].
     *
     * @return array{columns: array<string, array{letter: string, format: ?string}>, last: string}
     */
    public static function header(Worksheet $sheet, string $variant, array $extra = []): array
    {
        $columns = [];
        $col = 1;
        foreach ([...self::definition($variant), ...$extra] as $column) {
            [$key, $label, $width] = $column;
            $subs = $column[4] ?? [];
            $first = Coordinate::stringFromColumnIndex($col);
            $sheet->setCellValue("{$first}2", $label);
            if ($subs) {
                $sheet->mergeCells($first.'2:'.Coordinate::stringFromColumnIndex($col + count($subs) - 1).'2');
                foreach ($subs as [$subKey, $subLabel, $format]) {
                    $letter = Coordinate::stringFromColumnIndex($col++);
                    $sheet->setCellValue("{$letter}3", $subLabel);
                    $sheet->getColumnDimension($letter)->setWidth($width);
                    $columns[$subKey] = ['letter' => $letter, 'format' => $format];
                }

                continue;
            }
            $sheet->mergeCells("{$first}2:{$first}3");
            $sheet->getColumnDimension($first)->setWidth($width);
            $columns[$key] = ['letter' => $first, 'format' => $column[3] ?? null];
            $col++;
        }

        $last = Coordinate::stringFromColumnIndex($col - 1);
        $sheet->setCellValue('A1', self::title($variant));
        $sheet->mergeCells("A1:{$last}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        Xlsx::headerStyle($sheet, "A2:{$last}3");
        $sheet->getStyle("A2:{$last}3")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getRowDimension(2)->setRowHeight(42);
        $sheet->freezePane('A4');

        return ['columns' => $columns, 'last' => $last];
    }
}
