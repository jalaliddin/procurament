<?php

namespace App\Services\Reports;

use App\Models\Category;
use App\Services\Access\DataScope;
use Carbon\CarbonImmutable;

/**
 * Dashboard va hisobotlar uchun umumiy filtrlar. Tashkilot va kategoriya filtrlari
 * quyi elementlarni ham qamraydi. Filtrlar faqat foydalanuvchi ko‘rish doirasi ustidan qo‘llanadi.
 */
final class ReportFilters
{
    /** @var array<int>|null */
    private ?array $orgIds = null;

    /** @var array<int>|null */
    private ?array $catIds = null;

    /**
     * @param  array<int, string>|null  $statuses  xarid so‘rovi statuslari
     */
    public function __construct(
        public readonly ?int $year = null,
        public readonly ?int $organizationId = null,
        public readonly ?int $departmentId = null,
        public readonly ?int $categoryId = null,
        public readonly ?array $statuses = null,
        public readonly ?string $dateFrom = null,
        public readonly ?string $dateTo = null,
        public readonly ?int $warehouseId = null,
        public readonly ?int $sscOrganizationId = null,
        public readonly ?array $assignmentStatuses = null,
    ) {}

    public static function fromArray(array $data): self
    {
        $int = fn (string $key) => isset($data[$key]) && $data[$key] !== '' ? (int) $data[$key] : null;
        $list = function (string $key) use ($data) {
            $value = $data[$key] ?? null;
            if (is_string($value)) {
                $value = array_values(array_filter(explode(',', $value)));
            }

            return $value ?: null;
        };

        return new self(
            year: $int('year'),
            organizationId: $int('organization_id'),
            departmentId: $int('department_id'),
            categoryId: $int('category_id'),
            statuses: $list('status'),
            dateFrom: $data['date_from'] ?? null,
            dateTo: $data['date_to'] ?? null,
            warehouseId: $int('warehouse_id'),
            sscOrganizationId: $int('ssc_organization_id'),
            assignmentStatuses: $list('assignment_status'),
        );
    }

    public static function currentYear(): int
    {
        return (int) CarbonImmutable::now(config('app.display_timezone'))->year;
    }

    /** @return array<int>|null tanlangan tashkilot va uning quyi tashkilotlari */
    public function organizationIds(): ?array
    {
        if ($this->organizationId === null) {
            return null;
        }

        return $this->orgIds ??= app(DataScope::class)->descendantIds($this->organizationId);
    }

    /** @return array<int>|null tanlangan kategoriya va subkategoriyalar */
    public function categoryIds(): ?array
    {
        if ($this->categoryId === null) {
            return null;
        }

        return $this->catIds ??= Category::withDescendantIds($this->categoryId);
    }

    /** Eksport sarlavhasi uchun qisqa tavsif. */
    public function describe(): array
    {
        return array_filter([
            'year' => $this->year,
            'organization_id' => $this->organizationId,
            'department_id' => $this->departmentId,
            'category_id' => $this->categoryId,
            'status' => $this->statuses,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'warehouse_id' => $this->warehouseId,
            'ssc_organization_id' => $this->sscOrganizationId,
            'assignment_status' => $this->assignmentStatuses,
        ], fn ($v) => $v !== null);
    }
}
