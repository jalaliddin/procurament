<?php

namespace App\Services\Reports\Definitions;

use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Reports\Report;
use App\Services\Reports\ReportFilters;
use App\Support\Money;
use Illuminate\Support\Carbon;

/**
 * 8. Ombor qoldiqlari va harakatlari (aylanma qaydnoma): davr boshidagi qoldiq, kirim, chiqim,
 * davr oxiridagi qoldiq. Davr — yil yoki sana oralig‘i (Asia/Tashkent).
 */
class StockReport extends Report
{
    public function key(): string
    {
        return 'stock';
    }

    public function title(): string
    {
        return 'Ombor qoldiqlari va harakatlari';
    }

    public function description(): string
    {
        return 'Davr boshidagi qoldiq, kirim, chiqim va davr oxiridagi qoldiq; joriy rezerv va qiymat.';
    }

    public function permissions(): array
    {
        return ['stock.view'];
    }

    public function filters(): array
    {
        return ['year', 'date_range', 'organization', 'warehouse', 'category'];
    }

    public function columns(): array
    {
        return [
            'warehouse' => ['label' => 'Ombor', 'type' => 'text', 'width' => 22],
            'code' => ['label' => 'Kodi', 'type' => 'text', 'width' => 12],
            'name' => ['label' => 'TMB nomi', 'type' => 'text', 'width' => 32],
            'category' => ['label' => 'Kategoriya', 'type' => 'text', 'width' => 20],
            'unit' => ['label' => 'Birlik', 'type' => 'text', 'width' => 8],
            'opening' => ['label' => 'Davr boshiga', 'type' => 'qty', 'width' => 12],
            'incoming' => ['label' => 'Kirim', 'type' => 'qty', 'width' => 12],
            'outgoing' => ['label' => 'Chiqim', 'type' => 'qty', 'width' => 12],
            'closing' => ['label' => 'Davr oxiriga', 'type' => 'qty', 'width' => 12],
            'reserved' => ['label' => 'Rezervda (joriy)', 'type' => 'qty', 'width' => 12],
            'price' => ['label' => 'Oxirgi narx', 'type' => 'money', 'width' => 14],
            'value' => ['label' => 'Qiymati (davr oxiri)', 'type' => 'money', 'width' => 16, 'sum' => true],
        ];
    }

    public function rows(User $user, ReportFilters $f): iterable
    {
        [$start] = $this->period($f);
        $base = new ReportFilters(organizationId: $f->organizationId, categoryId: $f->categoryId, warehouseId: $f->warehouseId);

        $moves = $this->queries->stockMovements($user, $f)
            ->selectRaw('stock_movements.warehouse_id as w, stock_movements.catalog_item_id as c')
            ->selectRaw('SUM(CASE WHEN stock_movements.quantity_change > 0 THEN stock_movements.quantity_change ELSE 0 END) as incoming')
            ->selectRaw('SUM(CASE WHEN stock_movements.quantity_change < 0 THEN -stock_movements.quantity_change ELSE 0 END) as outgoing')
            ->groupBy('stock_movements.warehouse_id', 'stock_movements.catalog_item_id')
            ->toBase()->get()->keyBy(fn ($r) => $r->w.':'.$r->c);

        $opening = $start === null ? collect() : StockMovement::query()
            ->whereIn('id', $this->queries->stockMovements($user, $base)
                ->where('stock_movements.created_at', '<', $start)
                ->selectRaw('MAX(stock_movements.id)')
                ->groupBy('stock_movements.warehouse_id', 'stock_movements.catalog_item_id'))
            ->get(['warehouse_id', 'catalog_item_id', 'balance_after'])
            ->keyBy(fn ($m) => $m->warehouse_id.':'.$m->catalog_item_id);

        $paths = self::categoryPaths();
        $balances = $this->queries->stockBalances($user, $base)
            ->with(['warehouse:id,name', 'catalogItem' => fn ($q) => $q->withTrashed()->with('unit:id,short_name')])
            ->join('warehouses', 'warehouses.id', '=', 'stock_balances.warehouse_id')
            ->join('catalog_items', 'catalog_items.id', '=', 'stock_balances.catalog_item_id')
            ->orderBy('warehouses.name')->orderBy('catalog_items.name')
            ->select('stock_balances.*')->get();

        foreach ($balances as $b) {
            /** @var StockBalance $b */
            $key = $b->warehouse_id.':'.$b->catalog_item_id;
            $open = Money::normalize((string) ($opening[$key]->balance_after ?? '0'), Money::QUANTITY_SCALE);
            $in = Money::normalize((string) ($moves[$key]->incoming ?? '0'), Money::QUANTITY_SCALE);
            $out = Money::normalize((string) ($moves[$key]->outgoing ?? '0'), Money::QUANTITY_SCALE);
            $close = Money::sub(Money::addQty($open, $in), $out, Money::QUANTITY_SCALE);
            if (Money::compare($open, '0') === 0 && Money::compare($in, '0') === 0 && Money::compare($out, '0') === 0 && Money::compare($close, '0') === 0) {
                continue;
            }
            $price = $b->last_unit_price !== null ? (string) $b->last_unit_price : null;
            yield [
                'warehouse' => $b->warehouse?->name,
                'code' => $b->catalogItem?->code,
                'name' => $b->catalogItem?->name,
                'category' => $paths[$b->catalogItem?->category_id] ?? null,
                'unit' => $b->catalogItem?->unit?->short_name,
                'opening' => $open,
                'incoming' => $in,
                'outgoing' => $out,
                'closing' => $close,
                'reserved' => (string) $b->reserved_quantity,
                'price' => $price,
                'value' => $price !== null ? Money::multiply($close, $price) : null,
            ];
        }
    }

    /** @return array{0: ?Carbon, 1: ?Carbon} UTC chegaralar */
    private function period(ReportFilters $f): array
    {
        $tz = config('app.display_timezone');
        if ($f->dateFrom || $f->dateTo) {
            return [
                $f->dateFrom ? Carbon::parse($f->dateFrom, $tz)->startOfDay()->utc() : null,
                $f->dateTo ? Carbon::parse($f->dateTo, $tz)->addDay()->startOfDay()->utc() : null,
            ];
        }
        if ($f->year) {
            return [Carbon::create($f->year, 1, 1, 0, 0, 0, $tz)->utc(), Carbon::create($f->year + 1, 1, 1, 0, 0, 0, $tz)->utc()];
        }

        return [null, null];
    }
}
