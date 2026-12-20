<?php

namespace App\Services\Export;

use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Support\Excel\Xlsx;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StockExport
{
    public function balances(Builder $query): StreamedResponse
    {
        [$spreadsheet, $sheet] = Xlsx::create('Ombor qoldiqlari');
        $row = Xlsx::titleRows($sheet, [__('Ombor qoldiqlari'), $this->stamp()]);
        $rows = $query->lazy(500)->map(fn (StockBalance $b) => [
            $b->warehouse?->name, $b->catalogItem?->code, $b->catalogItem?->name, $b->catalogItem?->category?->name,
            $b->catalogItem?->unit?->short_name, (string) $b->quantity, (string) $b->reserved_quantity, $b->availableQuantity(),
            $b->last_unit_price !== null ? (string) $b->last_unit_price : null,
            $b->last_unit_price !== null ? Money::multiply((string) $b->quantity, (string) $b->last_unit_price) : null,
        ]);
        Xlsx::table($sheet, $row, [
            ['label' => 'Ombor', 'width' => 24], ['label' => 'Katalog kodi', 'width' => 14], ['label' => 'Nomi', 'width' => 40],
            ['label' => 'Kategoriya', 'width' => 20], ['label' => 'Birlik', 'width' => 10], ['label' => 'Qoldiq', 'format' => 'qty', 'width' => 12],
            ['label' => 'Rezervda', 'format' => 'qty', 'width' => 12], ['label' => 'Mavjud', 'format' => 'qty', 'width' => 12],
            ['label' => 'Oxirgi narx', 'format' => 'money', 'width' => 16], ['label' => 'Qiymati', 'format' => 'money', 'width' => 18],
        ], $rows);
        $sheet->freezePane('A'.($row + 1));

        return Xlsx::download($spreadsheet, 'ombor-qoldiqlari-'.now()->format('Y-m-d').'.xlsx');
    }

    public function movements(Builder $query): StreamedResponse
    {
        [$spreadsheet, $sheet] = Xlsx::create('Ombor harakatlari');
        $row = Xlsx::titleRows($sheet, [__('Ombor kirim/chiqim tarixi'), $this->stamp()]);
        $tz = config('app.display_timezone');
        $rows = $query->lazy(500)->map(fn (StockMovement $m) => [
            $m->created_at?->timezone($tz)->format('d.m.Y H:i'), $m->number, $m->type->label(), $m->warehouse?->name,
            $m->catalogItem?->code, $m->catalogItem?->name, $m->catalogItem?->unit?->short_name,
            (string) $m->quantity_change, (string) $m->reserved_change, (string) $m->balance_after, (string) $m->reserved_after,
            $m->unit_price !== null ? (string) $m->unit_price : null, $m->document_number, $m->comment, $m->user?->name,
        ]);
        Xlsx::table($sheet, $row, [
            ['label' => 'Sana', 'width' => 16], ['label' => 'Raqam', 'width' => 16], ['label' => 'Turi', 'width' => 18], ['label' => 'Ombor', 'width' => 22],
            ['label' => 'Katalog kodi', 'width' => 14], ['label' => 'Nomi', 'width' => 36], ['label' => 'Birlik', 'width' => 9],
            ['label' => 'Qoldiq o‘zgarishi', 'format' => 'qty', 'width' => 14], ['label' => 'Rezerv o‘zgarishi', 'format' => 'qty', 'width' => 14],
            ['label' => 'Qoldiq (keyin)', 'format' => 'qty', 'width' => 14], ['label' => 'Rezerv (keyin)', 'format' => 'qty', 'width' => 14],
            ['label' => 'Narx', 'format' => 'money', 'width' => 14], ['label' => 'Hujjat', 'width' => 16], ['label' => 'Izoh', 'width' => 30], ['label' => 'Foydalanuvchi', 'width' => 22],
        ], $rows);
        $sheet->freezePane('A'.($row + 1));

        return Xlsx::download($spreadsheet, 'ombor-harakatlari-'.now()->format('Y-m-d').'.xlsx');
    }

    private function stamp(): string
    {
        return __('Sana: :date', ['date' => now()->timezone(config('app.display_timezone'))->format('d.m.Y H:i')]);
    }
}
