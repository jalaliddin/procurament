<?php

namespace App\Services\Import;

use App\Exceptions\BusinessRuleException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Excel faylni o‘qiydi: sarlavha qatorini nomlar bo‘yicha topadi (ustunlar tartibi muhim emas),
 * bo‘sh qatorlarni tashlab ketadi va har bir qatorni Excel’dagi haqiqiy raqami bilan qaytaradi.
 */
class SpreadsheetReader
{
    /**
     * @param  array<string, array{label: string, aliases?: string[]}>  $columns
     * @param  array<int, string[]>  $requiredGroups  har bir guruhdan kamida bitta ustun bo‘lishi shart
     * @return array<int, array<string, mixed>> rowNumber => [columnKey => value]
     */
    public function read(string $path, array $columns, array $requiredGroups, int $maxRows): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);
            $sheet = $reader->load($path)->getSheet(0);
            $data = $sheet->toArray(null, true, false, false);
        } catch (Throwable $e) {
            report($e);
            throw new BusinessRuleException(__('Faylni o‘qib bo‘lmadi. Iltimos, shablon asosidagi .xlsx fayldan foydalaning.'), [], 'invalid_file');
        }

        [$headerIndex, $map] = $this->findHeader($data, $columns);

        $missing = [];
        foreach ($requiredGroups as $group) {
            if (! array_intersect($group, $map)) {
                $missing[] = implode(' / ', array_map(fn ($k) => $columns[$k]['label'], $group));
            }
        }
        if ($headerIndex === null || $missing) {
            throw new BusinessRuleException(
                __('Faylda majburiy ustunlar topilmadi: :cols. Shablonni yuklab olib, undagi sarlavhalardan foydalaning.', ['cols' => implode(', ', $missing ?: array_map(fn ($c) => $c['label'], $columns))]),
                [], 'invalid_file'
            );
        }

        $rows = [];
        foreach ($data as $index => $cells) {
            if ($index <= $headerIndex) {
                continue;
            }
            $row = [];
            $empty = true;
            foreach ($map as $colIndex => $key) {
                $value = $cells[$colIndex] ?? null;
                if (is_string($value)) {
                    $value = trim(preg_replace('/\s+/u', ' ', $value));
                    $value = $value === '' ? null : $value;
                }
                $row[$key] = $value;
                $empty = $empty && $value === null;
            }
            if (! $empty) {
                $rows[$index + 1] = $row;
            }
        }

        if ($rows === []) {
            throw new BusinessRuleException(__('Faylda ma’lumot qatorlari topilmadi.'), [], 'empty_file');
        }
        if (count($rows) > $maxRows) {
            throw new BusinessRuleException(__('Faylda :max tadan ortiq qator bor (:count). Faylni bo‘lib yuklang.', ['max' => $maxRows, 'count' => count($rows)]), [], 'too_many_rows');
        }

        return $rows;
    }

    /**
     * Dastlabki 10 qatordan kamida 2 ta tanish sarlavhasi bor qatorni topadi.
     * Sarlavha ikki qatorli bo‘lishi mumkin (birlashtirilgan «1-квартал» ostida «Кол-во» va «Сумма»):
     * keyingi qator bilan birga ko‘proq ustun tanilsa — ma’lumot uchinchi qatordan boshlanadi.
     */
    private function findHeader(array $data, array $columns): array
    {
        $aliases = [];
        foreach ($columns as $key => $column) {
            foreach (array_merge([$column['label']], $column['aliases'] ?? []) as $alias) {
                $aliases[self::normalize($alias)] = $key;
            }
        }

        foreach (array_slice($data, 0, 10, true) as $index => $cells) {
            $map = [];
            foreach ($cells as $colIndex => $value) {
                $this->assign($map, $colIndex, [(string) $value], $aliases);
            }
            if (count($map) < 2) {
                continue;
            }
            if (isset($data[$index + 1])) {
                $double = $this->doubleRowMap($cells, $data[$index + 1], $aliases);
                if (count($double) > count($map)) {
                    return [$index + 1, $double];
                }
            }

            return [$index, $map];
        }

        return [null, []];
    }

    /** Ikki qatorli sarlavha: «yuqori + pastki» (yuqori bo‘sh bo‘lsa — chapdagi birlashtirilgan yuqori), keyin yuqori, keyin pastki. */
    private function doubleRowMap(array $top, array $bottom, array $aliases): array
    {
        $map = [];
        $group = null;
        $columns = array_unique(array_merge(array_keys($top), array_keys($bottom)));
        sort($columns);
        foreach ($columns as $colIndex) {
            $upper = trim((string) ($top[$colIndex] ?? ''));
            $lower = trim((string) ($bottom[$colIndex] ?? ''));
            if ($upper !== '') {
                $group = $upper;
            } elseif ($lower === '') {
                $group = null;

                continue;
            }
            $candidates = [];
            if ($lower !== '' && $group !== null) {
                $candidates[] = $group.' '.$lower;
            }
            if ($upper !== '') {
                $candidates[] = $upper;
            }
            if ($lower !== '') {
                $candidates[] = $lower;
            }
            $this->assign($map, $colIndex, $candidates, $aliases);
        }

        return $map;
    }

    private function assign(array &$map, int $colIndex, array $labels, array $aliases): void
    {
        foreach ($labels as $label) {
            $key = $aliases[self::normalize($label)] ?? null;
            if ($key !== null && ! in_array($key, $map, true)) {
                $map[$colIndex] = $key;

                return;
            }
        }
    }

    public static function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/\(.*?\)|\*/u', '', $value);
        $value = str_replace(['‘', '’', 'ʻ', 'ʼ', '`', "'", 'ʹ'], '', $value);

        return trim(preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * «1 200 000,50», «1,200,000.50», 1200000.5 → «1200000.5». Noto‘g‘ri bo‘lsa null.
     */
    public static function number(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return rtrim(rtrim(sprintf('%.6F', $value), '0'), '.');
        }
        $s = str_replace([' ', "\u{00A0}", "\u{202F}"], '', (string) $value);
        if (str_contains($s, ',') && str_contains($s, '.')) {
            $s = strrpos($s, ',') > strrpos($s, '.') ? str_replace(['.', ','], ['', '.'], $s) : str_replace(',', '', $s);
        } elseif (substr_count($s, ',') === 1) {
            $s = str_replace(',', '.', $s);
        } elseif (substr_count($s, ',') > 1) {
            $s = str_replace(',', '', $s);
        }

        return preg_match('/^-?\d+(\.\d+)?$/', $s) ? $s : null;
    }

    public static function decimals(string $number): int
    {
        $pos = strpos($number, '.');

        return $pos === false ? 0 : strlen(rtrim(substr($number, $pos + 1), '0'));
    }
}
