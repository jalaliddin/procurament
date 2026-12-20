<?php

namespace App\Services\Import;

use App\Exceptions\BusinessRuleException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * 1C «Отчет по складу» hisoboti: bir varaqda bir nechta ombor bo‘limi bo‘lishi mumkin.
 * Har bo‘lim: «Отчет по складу <nomi>» → «Код | Наименование | Ед. изм. | Остаток на dd.mm.yyyy» →
 * «Итого» (jami) → «Итого по <guruh> (<hisob>)» guruh qatorlari va ularning ostida tovarlar.
 */
class StockReport1cParser
{
    /** 1C tovar kodi Excel’da 00000000000 formatida ko‘rinadi: raqamli kod shu uzunlikkacha nol bilan to‘ldiriladi. */
    public const CODE_LENGTH = 11;

    /**
     * @return array<int, array{title: string, date: ?string, rows: array<int, array{code: mixed, name: ?string, unit: ?string, quantity: mixed, group: ?string, group_code: ?string}>}>
     */
    public function parse(string $path): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $reader->setReadEmptyCells(false);
            $data = $reader->load($path)->getSheet(0)->toArray(null, true, false, false);
        } catch (Throwable $e) {
            report($e);
            throw new BusinessRuleException(__('Faylni o‘qib bo‘lmadi. 1C’dan «Отчет по складу» hisobotini Excel (.xls yoki .xlsx) ko‘rinishida saqlang.'), [], 'invalid_file');
        }

        $sections = [];
        $current = null;
        $columns = null;
        $group = null;
        foreach ($data as $index => $cells) {
            $cells = array_map(fn ($v) => is_string($v) ? (trim(preg_replace('/\s+/u', ' ', $v)) ?: null) : $v, $cells);

            $title = $this->sectionTitle($cells);
            if ($title !== null) {
                $sections[] = ['title' => $title, 'date' => null, 'rows' => [], 'has_header' => false];
                $current = array_key_last($sections);
                $columns = null;
                $group = null;

                continue;
            }

            $header = $this->headerColumns($cells, $data[$index + 1] ?? []);
            if ($header !== null) {
                if ($current === null) {
                    $sections[] = ['title' => __('Hisobot'), 'date' => null, 'rows' => [], 'has_header' => false];
                    $current = array_key_last($sections);
                }
                $columns = $header;
                $sections[$current]['date'] = $header['date'];
                $sections[$current]['has_header'] = true;

                continue;
            }
            if ($columns === null) {
                continue;
            }

            $code = $cells[$columns['code']] ?? null;
            if (is_string($code) && mb_stripos($code, 'Итого') === 0) {
                if (preg_match('/^Итого по\s+(.+?)(?:\s*\(([^()]+)\))?$/u', $code, $m)) {
                    $group = ['name' => trim($m[1]), 'code' => isset($m[2]) ? trim($m[2]) : null];
                }

                continue;
            }
            $name = $cells[$columns['name']] ?? null;
            if ($code === null && $name === null) {
                continue;
            }
            $sections[$current]['rows'][$index + 1] = [
                'code' => $code,
                'name' => $name !== null ? (string) $name : null,
                'unit' => $columns['unit'] !== null && isset($cells[$columns['unit']]) ? (string) $cells[$columns['unit']] : null,
                'quantity' => $cells[$columns['quantity']] ?? null,
                'group' => $group['name'] ?? null,
                'group_code' => $group['code'] ?? null,
            ];
        }

        return array_values(array_map(
            fn (array $s) => ['title' => $s['title'], 'date' => $s['date'], 'rows' => $s['rows']],
            array_filter($sections, fn (array $s) => $s['has_header']),
        ));
    }

    /** Kod: raqamli bo‘lsa 11 xonagacha nol bilan to‘ldiriladi, aks holda o‘zgarishsiz. */
    public static function normalizeCode(mixed $code): ?string
    {
        if ($code === null || $code === '') {
            return null;
        }
        if (is_float($code) && floor($code) === $code) {
            $code = (int) $code;
        }
        $code = trim((string) $code);
        if ($code === '') {
            return null;
        }

        return ctype_digit($code) && strlen($code) < self::CODE_LENGTH ? str_pad($code, self::CODE_LENGTH, '0', STR_PAD_LEFT) : $code;
    }

    private function sectionTitle(array $cells): ?string
    {
        foreach ($cells as $value) {
            if (is_string($value) && preg_match('/^Отчет по складу\b\s*(.*)$/ui', $value, $m)) {
                return trim($m[1]) !== '' ? trim($m[1]) : __('Ombor');
            }
        }

        return null;
    }

    /** «Код», «Наименование», «Ед. изм.», «Остаток на …» ustunlari. «Остаток» ostida «Количество» bo‘lsa — o‘sha ustun. */
    private function headerColumns(array $cells, array $next): ?array
    {
        $found = ['code' => null, 'name' => null, 'unit' => null, 'quantity' => null, 'date' => null];
        foreach ($cells as $col => $value) {
            if (! is_string($value)) {
                continue;
            }
            $v = mb_strtolower($value);
            match (true) {
                $v === 'код' => $found['code'] ??= $col,
                $v === 'наименование' => $found['name'] ??= $col,
                str_starts_with($v, 'ед') && str_contains($v, 'изм') => $found['unit'] ??= $col,
                str_starts_with($v, 'остаток') || $v === 'количество' => $found['quantity'] ??= $col,
                default => null,
            };
            if (str_starts_with($v, 'остаток') && preg_match('/(\d{2})\.(\d{2})\.(\d{4})/', $v, $m)) {
                $found['date'] = "{$m[3]}-{$m[2]}-{$m[1]}";
            }
        }
        if ($found['code'] === null || $found['name'] === null || $found['quantity'] === null) {
            return null;
        }
        foreach ($next as $col => $value) {
            if ($col >= $found['quantity'] && is_string($value) && mb_strtolower(trim($value)) === 'количество') {
                $found['quantity'] = $col;
                break;
            }
        }

        return $found;
    }
}
