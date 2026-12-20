<?php

namespace App\Services\Reports;

use App\Enums\AssignmentStatus;
use App\Models\Category;
use App\Models\Department;
use App\Models\Organization;
use App\Models\RequestStatus;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Audit\ActivityLogger;
use App\Support\Excel\Xlsx;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ReportService
{
    /** PDF uchun qatorlar chegarasi (to‘liq ma’lumot — Excel’da). */
    public const PDF_ROW_LIMIT = 2000;

    /** @var array<int, class-string<Report>> */
    private const REPORTS = [
        Definitions\AnnualPlansReport::class,
        Definitions\ByOrganizationReport::class,
        Definitions\ByCategoryReport::class,
        Definitions\PurchaseRegisterReport::class,
        Definitions\ByStatusReport::class,
        Definitions\SscProcurementReport::class,
        Definitions\OverdueReport::class,
        Definitions\StockReport::class,
        Definitions\PlannedVsCompletedReport::class,
    ];

    public function __construct(private readonly ActivityLogger $logger) {}

    /** @return array<int, array> foydalanuvchiga ruxsat etilgan hisobotlar */
    public function available(User $user): array
    {
        return collect(self::REPORTS)
            ->map(fn ($class) => app($class))
            ->filter(fn (Report $r) => $r->allows($user))
            ->map(fn (Report $r) => $r->meta())
            ->values()->all();
    }

    public function find(string $key): Report
    {
        foreach (self::REPORTS as $class) {
            $report = app($class);
            if ($report->key() === $key) {
                return $report;
            }
        }

        throw new NotFoundHttpException(__('Hisobot topilmadi.'));
    }

    /**
     * Jadval ma’lumoti: jami barcha qatorlar bo‘yicha, qatorlar — sahifa bo‘yicha.
     */
    public function data(Report $report, User $user, ReportFilters $f, int $page, int $perPage): array
    {
        $columns = $report->columns();
        $totals = $this->emptyTotals($columns);
        $rows = [];
        $count = 0;
        $from = ($page - 1) * $perPage;

        foreach ($report->rows($user, $f) as $row) {
            $this->accumulate($totals, $columns, $row);
            if ($count >= $from && $count < $from + $perPage) {
                $rows[] = $row;
            }
            $count++;
        }

        return [
            'report' => $report->meta(),
            'columns' => $this->columnsMeta($columns),
            'rows' => $rows,
            'totals' => $report->finalizeTotals($totals),
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $count,
                'last_page' => max(1, (int) ceil($count / $perPage)),
                'filters' => $f->describe(),
                'generated_at' => now()->toIso8601ZuluString(),
            ],
        ];
    }

    public function export(Report $report, User $user, ReportFilters $f, string $format): Response
    {
        $columns = $report->columns();
        $totals = $this->emptyTotals($columns);
        $rows = [];
        $count = 0;
        foreach ($report->rows($user, $f) as $row) {
            $this->accumulate($totals, $columns, $row);
            if ($format === 'xlsx' || $count < self::PDF_ROW_LIMIT) {
                $rows[] = $row;
            }
            $count++;
        }
        $totals = $report->finalizeTotals($totals);

        $this->logger->log('report.exported', null, ['properties' => [
            'report' => $report->key(), 'format' => $format, 'rows' => $count, 'filters' => $f->describe(),
        ]]);

        $header = [
            'title' => $report->title(),
            'filters' => $this->describeFilters($f),
            'generated' => __('Tuzildi: :date, :user', [
                'date' => now()->timezone(config('app.display_timezone'))->format('d.m.Y H:i'),
                'user' => $user->name,
            ]),
        ];
        $filename = $report->key().'-'.now()->timezone(config('app.display_timezone'))->format('Y-m-d');

        return $format === 'pdf'
            ? $this->pdf($header, $columns, $rows, $totals, $count, $filename.'.pdf')
            : $this->xlsx($header, $columns, $rows, $totals, $filename.'.xlsx');
    }

    /** Filtrlarni o‘qiladigan matnga aylantiradi (eksport sarlavhasi uchun). */
    public function describeFilters(ReportFilters $f): string
    {
        $parts = [];
        if ($f->year) {
            $parts[] = __('Yil: :v', ['v' => $f->year]);
        }
        if ($f->dateFrom || $f->dateTo) {
            $fmt = fn (?string $d) => $d ? Carbon::parse($d)->format('d.m.Y') : '…';
            $parts[] = __('Davr: :from — :to', ['from' => $fmt($f->dateFrom), 'to' => $fmt($f->dateTo)]);
        }
        if ($f->organizationId) {
            $parts[] = __('Tashkilot: :v', ['v' => Organization::withTrashed()->find($f->organizationId)?->name]);
        }
        if ($f->departmentId) {
            $parts[] = __('Bo‘lim: :v', ['v' => Department::withTrashed()->find($f->departmentId)?->name]);
        }
        if ($f->categoryId) {
            $parts[] = __('Kategoriya: :v', ['v' => Category::withTrashed()->find($f->categoryId)?->name]);
        }
        if ($f->warehouseId) {
            $parts[] = __('Ombor: :v', ['v' => Warehouse::withTrashed()->find($f->warehouseId)?->name]);
        }
        if ($f->sscOrganizationId) {
            $parts[] = __('SSC: :v', ['v' => Organization::withTrashed()->find($f->sscOrganizationId)?->name]);
        }
        if ($f->statuses) {
            $map = RequestStatus::map();
            $parts[] = __('Holat: :v', ['v' => implode(', ', array_map(fn ($s) => $map[$s]['name'] ?? $s, $f->statuses))]);
        }
        if ($f->assignmentStatuses) {
            $parts[] = __('Topshiriq holati: :v', ['v' => implode(', ', array_map(fn ($s) => AssignmentStatus::tryFrom($s)?->label() ?? $s, $f->assignmentStatuses))]);
        }

        return $parts ? implode('; ', $parts) : __('Filtrlar: yo‘q');
    }

    /** Excel/PDF uchun qiymat matni. */
    public static function displayValue(mixed $value, string $type): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($type) {
            'badge' => is_array($value) ? ($value['label'] ?? null) : (string) $value,
            'date' => Carbon::parse($value)->format('d.m.Y'),
            'datetime' => Carbon::parse($value)->timezone(config('app.display_timezone'))->format('d.m.Y H:i'),
            'money' => number_format((float) $value, 2, ',', ' '),
            'qty' => rtrim(rtrim(number_format((float) $value, 3, ',', ' '), '0'), ','),
            'percent' => str_replace('.', ',', (string) $value).'%',
            default => (string) $value,
        };
    }

    private function xlsx(array $header, array $columns, array $rows, array $totals, string $filename): Response
    {
        [$spreadsheet, $sheet] = Xlsx::create($header['title']);
        $start = Xlsx::titleRows($sheet, [$header['title'], $header['filters'], $header['generated']]);
        $xlsxColumns = [];
        foreach ($columns as $col) {
            $xlsxColumns[] = ['label' => $col['label'], 'width' => $col['width'] ?? 14, 'format' => match ($col['type']) {
                'money' => 'money', 'qty', 'percent' => 'qty', 'int', 'year' => 'int', default => null,
            }];
        }
        $mapRow = fn (array $row) => array_map(fn ($key, $col) => match ($col['type']) {
            'money', 'qty', 'int', 'year', 'percent' => $row[$key] ?? null,
            default => self::displayValue($row[$key] ?? null, $col['type']),
        }, array_keys($columns), $columns);

        $last = Xlsx::table($sheet, $start, $xlsxColumns, array_map($mapRow, $rows));
        if ($this->hasTotals($columns)) {
            $totalRow = $last + 1;
            $values = $mapRow($totals);
            $values[0] = __('Jami');
            foreach ($values as $i => $value) {
                Xlsx::write($sheet, Coordinate::stringFromColumnIndex($i + 1).$totalRow, $value, $i === 0 ? null : $xlsxColumns[$i]['format']);
            }
            $lastCol = Coordinate::stringFromColumnIndex(count($columns));
            $sheet->getStyle("A{$totalRow}:{$lastCol}{$totalRow}")->getFont()->setBold(true);
        }
        $sheet->freezePane('A'.($start + 1));

        return Xlsx::download($spreadsheet, $filename);
    }

    private function pdf(array $header, array $columns, array $rows, array $totals, int $count, string $filename): Response
    {
        $pdf = Pdf::setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'isFontSubsettingEnabled' => true])
            ->loadView('pdf.report', [
                'header' => $header,
                'columns' => $columns,
                'rows' => $rows,
                'totals' => $this->hasTotals($columns) ? $totals : null,
                'count' => $count,
                'truncated' => $count > count($rows),
                'limit' => self::PDF_ROW_LIMIT,
            ])
            ->setPaper('a4', count($columns) > 6 ? 'landscape' : 'portrait');

        return response($pdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    private function emptyTotals(array $columns): array
    {
        $totals = [];
        foreach ($columns as $key => $col) {
            if ($col['sum'] ?? false) {
                $totals[$key] = $col['type'] === 'int' ? 0 : ($col['type'] === 'qty' ? Money::zero(Money::QUANTITY_SCALE) : Money::zero());
            }
        }

        return $totals;
    }

    private function accumulate(array &$totals, array $columns, array $row): void
    {
        foreach ($totals as $key => $current) {
            $value = $row[$key] ?? null;
            if ($value === null || $value === '') {
                continue;
            }
            $totals[$key] = match ($columns[$key]['type']) {
                'int' => $current + (int) $value,
                'qty' => Money::addQty($current, (string) $value),
                default => Money::add($current, (string) $value),
            };
        }
    }

    private function hasTotals(array $columns): bool
    {
        return collect($columns)->contains(fn ($c) => $c['sum'] ?? false);
    }

    private function columnsMeta(array $columns): array
    {
        return array_map(fn ($key, $col) => array_filter([
            'key' => $key,
            'label' => $col['label'],
            'type' => $col['type'],
            'sum' => $col['sum'] ?? false,
            'link' => $col['link'] ?? null,
            'width' => $col['width'] ?? null,
        ], fn ($v) => $v !== null), array_keys($columns), $columns);
    }
}
