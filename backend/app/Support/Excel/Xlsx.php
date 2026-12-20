<?php

namespace App\Support\Excel;

use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Eksport va shablonlar uchun yagona uslubdagi XLSX yordamchilari. */
final class Xlsx
{
    public const MONEY = '#,##0.00';

    public const QTY = '#,##0.###';

    public static function create(string $title): array
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()->setCreator(config('app.name'))->setTitle($title);
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(mb_substr(self::sheetTitle($title), 0, 31));
        $spreadsheet->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);

        return [$spreadsheet, $sheet];
    }

    /**
     * Jadval yozadi. $columns: [['label' => ..., 'format' => money|qty|int|text|null, 'width' => int], ...]
     * $rows elementlari — ustunlar tartibidagi qiymatlar massivi. Oxirgi qator raqamini qaytaradi.
     */
    public static function table(Worksheet $sheet, int $startRow, array $columns, iterable $rows): int
    {
        foreach ($columns as $i => $column) {
            $col = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->setCellValue($col.$startRow, $column['label']);
            if (isset($column['width'])) {
                $sheet->getColumnDimension($col)->setWidth($column['width']);
            }
        }
        $lastCol = Coordinate::stringFromColumnIndex(count($columns));
        self::headerStyle($sheet, "A{$startRow}:{$lastCol}{$startRow}");

        $row = $startRow;
        foreach ($rows as $values) {
            $row++;
            foreach (array_values($values) as $i => $value) {
                self::write($sheet, Coordinate::stringFromColumnIndex($i + 1).$row, $value, $columns[$i]['format'] ?? null);
            }
        }

        if ($row > $startRow) {
            $sheet->getStyle("A{$startRow}:{$lastCol}{$row}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB('C9CED6');
            $sheet->getStyle('A'.($startRow + 1).":{$lastCol}{$row}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        }

        return $row;
    }

    public static function write(Worksheet $sheet, string $cell, mixed $value, ?string $format = null): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (in_array($format, ['money', 'qty', 'int'], true) && is_numeric($value)) {
            $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_NUMERIC);
            $sheet->getStyle($cell)->getNumberFormat()->setFormatCode(match ($format) {
                'money' => self::MONEY,
                'qty' => self::QTY,
                default => '0',
            });

            return;
        }
        // Matnni formula sifatida talqin qilinishidan himoya (CSV/Excel injection)
        $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
    }

    public static function headerStyle(Worksheet $sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E79');
        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
    }

    public static function titleRows(Worksheet $sheet, array $lines): int
    {
        $row = 0;
        foreach ($lines as $i => $line) {
            $row++;
            $sheet->setCellValueExplicit("A{$row}", (string) $line, DataType::TYPE_STRING);
            if ($i === 0) {
                $sheet->getStyle("A{$row}")->getFont()->setBold(true)->setSize(13);
            }
        }

        return $row + 1;
    }

    public static function download(Spreadsheet $spreadsheet, string $filename): StreamedResponse
    {
        $spreadsheet->setActiveSheetIndex(0);

        return new StreamedResponse(function () use ($spreadsheet) {
            (new XlsxWriter($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.self::asciiName($filename).'"; filename*=UTF-8\'\''.rawurlencode($filename),
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private static function sheetTitle(string $title): string
    {
        return str_replace(['*', ':', '/', '\\', '?', '[', ']'], ' ', $title);
    }

    private static function asciiName(string $name): string
    {
        return preg_replace('/[^A-Za-z0-9._-]+/', '_', Str::ascii($name)) ?: 'export.xlsx';
    }
}
