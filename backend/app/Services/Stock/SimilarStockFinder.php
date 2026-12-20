<?php

namespace App\Services\Stock;

use App\Models\PurchaseRequestItem;
use App\Models\StockBalance;
use App\Support\Money;

/** Ombordagi mavjud qoldiqlar orasidan matn bo‘yicha o‘xshash TMBlarni topadi. */
class SimilarStockFinder
{
    private const MIN_SCORE = 0.5;

    /**
     * @return array<int, array{catalog_item_id: int, code: ?string, name: string, unit: ?string, unit_id: int, warehouse_id: int, warehouse: string, available_quantity: string, score: int, same_unit: bool}>
     */
    public function find(string $query, ?int $excludeCatalogItemId, ?int $unitId, int $limit = 10): array
    {
        if (StockText::tokens($query) === []) {
            return [];
        }

        $rows = StockBalance::query()
            ->join('warehouses', 'warehouses.id', '=', 'stock_balances.warehouse_id')
            ->join('catalog_items', 'catalog_items.id', '=', 'stock_balances.catalog_item_id')
            ->leftJoin('units', 'units.id', '=', 'catalog_items.unit_id')
            ->where('warehouses.is_active', true)
            ->whereNull('warehouses.deleted_at')
            ->whereNull('catalog_items.deleted_at')
            ->whereRaw('stock_balances.quantity - stock_balances.reserved_quantity > 0')
            ->when($excludeCatalogItemId, fn ($q) => $q->where('stock_balances.catalog_item_id', '!=', $excludeCatalogItemId))
            ->select([
                'stock_balances.catalog_item_id', 'stock_balances.warehouse_id',
                'stock_balances.quantity', 'stock_balances.reserved_quantity',
                'warehouses.name as warehouse_name',
                'catalog_items.code', 'catalog_items.name', 'catalog_items.unit_id',
                'units.short_name as unit_name',
            ])
            ->cursor();

        $found = [];
        foreach ($rows as $row) {
            $score = StockText::score($query, (string) $row->name, $row->code);
            if ($score < self::MIN_SCORE) {
                continue;
            }
            $found[] = [
                'catalog_item_id' => (int) $row->catalog_item_id,
                'code' => $row->code,
                'name' => (string) $row->name,
                'unit' => $row->unit_name,
                'unit_id' => (int) $row->unit_id,
                'warehouse_id' => (int) $row->warehouse_id,
                'warehouse' => (string) $row->warehouse_name,
                'available_quantity' => Money::sub((string) $row->quantity, (string) $row->reserved_quantity, Money::QUANTITY_SCALE),
                'score' => (int) round($score * 100),
                'same_unit' => (int) $row->unit_id === $unitId,
            ];
        }

        usort($found, fn (array $a, array $b) => $b['score'] <=> $a['score']
            ?: Money::compare($b['available_quantity'], $a['available_quantity'])
            ?: strcmp($a['name'], $b['name']));

        return array_slice($found, 0, $limit);
    }

    public function defaultQuery(PurchaseRequestItem $item): string
    {
        return trim($item->name.' '.mb_substr((string) $item->specifications, 0, 120));
    }
}
