<?php

namespace App\Services\Reports;

use App\Models\Category;
use App\Models\User;
use App\Support\Money;

/**
 * Hisobot ta’rifi. Ma’lumot faqat ReportQueries orqali olinadi (ko‘rish doirasi majburiy).
 *
 * Ustun turlari: text, date (Y-m-d), datetime (ISO, UTC), money, qty, int, year, percent, badge (['label','color']).
 * `width` — Excel ustun kengligi (belgi); UI’da minimal kenglik sifatida ishlatiladi.
 * `sum` — jami qatorida yig‘iladi; `link` — qatordagi nisbiy URL maydoni.
 */
abstract class Report
{
    public function __construct(protected readonly ReportQueries $queries) {}

    abstract public function key(): string;

    abstract public function title(): string;

    abstract public function description(): string;

    /** reports.view dan tashqari kamida bittasi talab qilinadi. */
    abstract public function permissions(): array;

    /** Qo‘llanadigan filtrlar: year, date_range, organization, department, category, status, assignment_status, ssc_organization, warehouse. */
    abstract public function filters(): array;

    /** @return array<string, array{label: string, type: string, width?: int, sum?: bool, link?: string}> */
    abstract public function columns(): array;

    /** @return iterable<array<string, mixed>> */
    abstract public function rows(User $user, ReportFilters $f): iterable;

    public function allows(User $user): bool
    {
        return $user->can('reports.view') && $user->canAny($this->permissions());
    }

    /** Hisoblangan jami (masalan, foizlar) uchun moslash nuqtasi. */
    public function finalizeTotals(array $totals): array
    {
        return $totals;
    }

    public function meta(): array
    {
        return [
            'key' => $this->key(),
            'title' => $this->title(),
            'description' => $this->description(),
            'filters' => $this->filters(),
        ];
    }

    protected static function percent(string $part, string $whole): ?string
    {
        if (Money::compare($whole, '0') <= 0) {
            return null;
        }

        return Money::round(bcdiv(bcmul(Money::normalize($part, 6), '100', 6), Money::normalize($whole, 6), 6), 1);
    }

    protected static function badge(?string $label, ?string $color = 'gray'): ?array
    {
        return $label === null ? null : ['label' => $label, 'color' => $color ?? 'gray'];
    }

    /** @return array<int, string> kategoriya ID => «Ota / Bola» */
    protected static function categoryPaths(): array
    {
        $all = Category::withTrashed()->get(['id', 'parent_id', 'name'])->keyBy('id');
        $paths = [];
        foreach ($all as $id => $category) {
            $names = [$category->name];
            $parent = $category->parent_id;
            $guard = 0;
            while ($parent && isset($all[$parent]) && $guard++ < 10) {
                array_unshift($names, $all[$parent]->name);
                $parent = $all[$parent]->parent_id;
            }
            $paths[$id] = implode(' / ', $names);
        }

        return $paths;
    }
}
