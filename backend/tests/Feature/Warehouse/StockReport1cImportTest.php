<?php

namespace Tests\Feature\Warehouse;

use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Tests\TestCase;

/**
 * 1C «Отчет по складу» (.xls) bo‘yicha oylik tenglashtirish. Fayl asl hisobot tuzilishida, sun’iy ma’lumot bilan quriladi:
 * ikkita ombor bo‘limi, «Итого» va «Итого по <guruh> (<hisob>)» qatorlari, raqamli 1C kodlari.
 */
class StockReport1cImportTest extends TestCase
{
    private User $manager;

    private Warehouse $warehouse;

    private int $pcs;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $ssc = $this->organization(['type' => 'ssc']);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $ssc->id, 'name' => 'Markaziy ombor', 'code' => 'WH-1']);
        $this->manager = $this->userWithRole('ssc_warehouse_manager', ['organization_id' => $ssc->id]);
        $this->pcs = Unit::query()->where('code', 'PCS')->value('id');
    }

    /** @param array<int, array<int, mixed>> $sections bo‘lim sarlavhasi => [[kod, nom, birlik, qoldiq] yoki ['Итого по …']] */
    private function report(array $sections, string $name = 'Склад 14.09.26.xls'): UploadedFile
    {
        $rows = [[], [], []];
        foreach ($sections as $title => $lines) {
            $rows[] = [null, null, "Отчет по складу {$title}"];
            $rows[] = [null, null, 'За период 14 сентября 2026 г.'];
            $rows[] = [];
            $rows[] = [null, 'Код', 'Наименование', 'Ед. изм.', 'Остаток на 14.09.2026'];
            $rows[] = [null, null, null, null, 'Количество'];
            $rows[] = [null, 'Итого', null, null, 999];
            foreach ($lines as $line) {
                $rows[] = count($line) === 1 ? [null, $line[0], null, null, 1] : array_merge([null], $line);
            }
        }
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->setTitle('TDSheet')->fromArray($rows, null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'onec').'.xls';
        (new Xls($spreadsheet))->save($path);

        return new UploadedFile($path, $name, 'application/vnd.ms-excel', null, true);
    }

    private function standardReport(): UploadedFile
    {
        return $this->report([
            'Kladovshchik-2' => [
                ['Итого по Запасные части (1040)'],
                [70633, 'Nasos sanoat, 15 kVt', 'шт', 1],
                [61266, ' Avtomat ulagich 160A', 'дона', 3],
                [24063, 'Mis trubka 8 mm', 'пог.м', 248.5],
                ['Итого по Прочие материалы (1090)'],
                [59557, 'Rezina etik', 'Пара', 30],
                [61266, ' Avtomat ulagich 160A', 'дона', 2],
                [99001, 'Noma’lum birlikli tovar', 'м/к', 2],
                [12345, 'Band qilingan tovar', 'шт', 1],
                [54321, 'Kamaygan tovar', 'шт', 4],
                [11111, 'O‘zgarmagan tovar', 'шт', 6],
                [40404, 'Bitum', 'тн.', 0.0278],
            ],
            'Sklad №2 (F.I.Sh.)' => [
                ['Итого по Сырье и материалы (1010)'],
                [70001, 'Sharli kran Du 50', 'шт', 7],
            ],
        ]);
    }

    private function balance(string $code, string $qty, string $reserved = '0'): CatalogItem
    {
        $item = CatalogItem::factory()->create(['code' => $code, 'name' => "Tovar {$code}", 'unit_id' => $this->pcs]);
        StockBalance::query()->create(['warehouse_id' => $this->warehouse->id, 'catalog_item_id' => $item->id, 'quantity' => $qty, 'reserved_quantity' => $reserved]);

        return $item;
    }

    private function upload(UploadedFile $file, ?int $section = null, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->manager)->post('/api/v1/imports', array_filter([
            'type' => 'stock_report_1c', 'target_id' => $this->warehouse->id, 'file' => $file, 'section' => $section,
        ], fn ($v) => $v !== null));
    }

    private function rows(int $batchId): array
    {
        return collect($this->actingAs($this->manager)->getJson("/api/v1/imports/{$batchId}/rows?per_page=200")->assertOk()->json('data'))->keyBy('row_number')->all();
    }

    private function qty(CatalogItem $item): string
    {
        return (string) StockBalance::query()->where('warehouse_id', $this->warehouse->id)->where('catalog_item_id', $item->id)->value('quantity');
    }

    public function test_report_with_several_sections_asks_which_one_belongs_to_the_warehouse(): void
    {
        $this->upload($this->standardReport())->assertUnprocessable()
            ->assertJsonPath('code', 'section_required')
            ->assertJsonPath('details.sections.0.title', 'Kladovshchik-2')
            ->assertJsonPath('details.sections.0.items', 10)
            ->assertJsonPath('details.sections.0.date', '2026-09-14')
            ->assertJsonPath('details.sections.1.title', 'Sklad №2 (F.I.Sh.)')
            ->assertJsonPath('details.sections.1.items', 1);
        $this->assertSame(0, StockMovement::query()->count());

        // Bo‘lim nomi ombor nomiga mos kelsa — o‘zi tanlanadi
        $this->warehouse->update(['name' => 'Sklad №2']);
        $this->upload($this->standardReport())->assertCreated()->assertJsonPath('data.summary.section', 'Sklad №2 (F.I.Sh.)')->assertJsonPath('data.total_rows', 1);
    }

    public function test_preview_compares_report_with_current_stock_and_confirm_synchronises_it(): void
    {
        $reserved = $this->balance('00000012345', '5', '2');
        $decreased = $this->balance('00000054321', '10');
        $unchanged = $this->balance('00000011111', '6');
        $absent = $this->balance('KT-0001', '3');
        $absentReserved = $this->balance('KT-0002', '4', '1');

        $batch = $this->upload($this->standardReport(), section: 0)->assertCreated()->json('data');
        $this->assertSame(9, $batch['total_rows'], 'Takrorlangan kod bitta qatorga qo‘shiladi, «Итого» qatorlari o‘tkaziladi');
        $this->assertSame(7, $batch['valid_rows']);
        $this->assertSame(2, $batch['error_rows']);
        $summary = $batch['summary'];
        $this->assertSame(['created' => 5, 'increase' => 0, 'decrease' => 1, 'unchanged' => 1], array_intersect_key($summary, array_flip(['created', 'increase', 'decrease', 'unchanged'])));
        $this->assertSame('2026-09-14', $summary['report_date']);
        $this->assertSame(1, $summary['zeroed_count']);
        $this->assertSame('KT-0001', $summary['zeroed'][0]['code']);
        $this->assertSame(1, $summary['kept_count']);

        $rows = $this->rows($batch['id']);
        $this->assertSame('00000070633', $rows[11]['values']['code']);
        $this->assertSame('5', $rows[12]['raw']['quantity'], '61266 kodi ikki marta: 3 + 2');
        $this->assertStringContainsString('16', $rows[12]['raw']['note']);
        $this->assertSame('248.500', $rows[13]['values']['quantity']);
        $this->assertSame('unit', $rows[17]['errors'][0]['field']);
        $this->assertSame('quantity', $rows[18]['errors'][0]['field'], 'Band qilingan 2 tadan kam qilib bo‘lmaydi');
        $this->assertSame('-6.000', $rows[19]['values']['change']);
        $this->assertSame('0.028', $rows[21]['values']['quantity'], '4 kasr xonali tonna 3 xonagacha yaxlitlanadi');
        $this->assertStringContainsString('0.0278', $rows[21]['raw']['note']);
        $this->assertSame(0, StockMovement::query()->count(), 'Preview hech narsa yozmaydi');

        $this->actingAs($this->manager)->postJson("/api/v1/imports/{$batch['id']}/confirm", [])->assertUnprocessable()->assertJsonPath('code', 'has_errors');
        $this->actingAs($this->manager)->postJson("/api/v1/imports/{$batch['id']}/confirm", ['accept_partial' => true])->assertOk()
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.result.zeroed', 1)
            ->assertJsonPath('data.result.kept', 1);

        // Yangi tovarlar: 1C kodi 11 xonali, birlik tanilgan, kategoriya — 1C guruhi
        $pump = CatalogItem::query()->where('code', '00000070633')->firstOrFail();
        $this->assertSame('Nasos sanoat, 15 kVt', $pump->name);
        $this->assertSame('Запасные части', $pump->category->name);
        $this->assertSame('1C-1040', $pump->category->code);
        $this->assertSame('1.000', $this->qty($pump));
        $this->assertSame('5.000', $this->qty(CatalogItem::query()->where('code', '00000061266')->firstOrFail()));
        $boots = CatalogItem::query()->where('code', '00000059557')->firstOrFail();
        $this->assertSame('PAIR', $boots->unit->code);
        $this->assertSame('1C-1090', $boots->category->code);
        $this->assertSame('MTR', CatalogItem::query()->where('code', '00000024063')->firstOrFail()->unit->code);
        $this->assertFalse(CatalogItem::query()->where('code', '00000099001')->exists(), 'Xatoli qator yozilmaydi');

        $this->assertSame('5.000', $this->qty($reserved), 'Xatoli qator — o‘zgarishsiz');
        $this->assertSame('4.000', $this->qty($decreased));
        $this->assertSame('6.000', $this->qty($unchanged));
        $this->assertSame('0.000', $this->qty($absent), 'Hisobotda yo‘q tovar — 0');
        $this->assertSame('4.000', $this->qty($absentReserved), 'Band qilingan tovarga tegilmaydi');

        $decrease = StockMovement::query()->where('catalog_item_id', $decreased->id)->sole();
        $this->assertSame('adjustment', $decrease->type->value);
        $this->assertSame('-6.000', (string) $decrease->quantity_change);
        $this->assertStringContainsString('14.09.2026', $decrease->comment);
        $this->assertSame('initial', StockMovement::query()->where('catalog_item_id', $pump->id)->sole()->type->value);
        $this->assertFalse(StockMovement::query()->where('catalog_item_id', $unchanged->id)->exists());
        $this->assertSame(2, Category::query()->where('code', 'like', '1C-%')->count());

        // Xuddi shu hisobot qayta yuklansa — hech narsa o‘zgarmaydi
        $movements = StockMovement::query()->count();
        $again = $this->upload($this->standardReport(), section: 0)->assertCreated()->json('data');
        $this->assertSame(0, $again['summary']['created']);
        $this->assertSame(0, $again['summary']['zeroed_count']);
        $this->actingAs($this->manager)->postJson("/api/v1/imports/{$again['id']}/confirm", ['accept_partial' => true])->assertOk();
        $this->assertSame($movements, StockMovement::query()->count());
    }

    public function test_only_users_who_manage_this_warehouse_can_import(): void
    {
        $staff = $this->userWithRole('department_staff');
        $this->upload($this->standardReport(), section: 0, user: $staff)->assertForbidden();

        $other = $this->userWithRole('ssc_warehouse_manager', ['organization_id' => $this->organization(['type' => 'ssc'])->id]);
        $this->upload($this->standardReport(), section: 0, user: $other)->assertForbidden();
    }

    public function test_file_that_is_not_a_1c_stock_report_is_rejected(): void
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([['Katalog kodi', 'Miqdor'], ['NB-001', 5]]);
        $path = tempnam(sys_get_temp_dir(), 'onec').'.xls';
        (new Xls($spreadsheet))->save($path);

        $this->upload(new UploadedFile($path, 'x.xls', 'application/vnd.ms-excel', null, true))->assertUnprocessable()->assertJsonPath('code', 'invalid_file');
    }
}
