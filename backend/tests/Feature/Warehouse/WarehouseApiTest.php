<?php

namespace Tests\Feature\Warehouse;

use App\Models\CatalogItem;
use App\Models\Organization;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\StockService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Concerns\CreatesRequestItems;
use Tests\TestCase;

class WarehouseApiTest extends TestCase
{
    use CreatesRequestItems;

    private Organization $ssc;

    private Warehouse $warehouse;

    private User $manager;

    private CatalogItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ssc = $this->organization(['type' => 'ssc']);
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->ssc->id, 'name' => 'Markaziy ombor']);
        $this->manager = $this->userWithRole('ssc_warehouse_manager', ['organization_id' => $this->ssc->id]);
        $this->item = CatalogItem::factory()->create(['code' => 'NB-001', 'name' => 'Noutbuk']);
    }

    private function receipt(string $qty = '10')
    {
        return $this->actingAs($this->manager)->postJson('/api/v1/stock-movements', [
            'warehouse_id' => $this->warehouse->id, 'catalog_item_id' => $this->item->id, 'type' => 'receipt', 'quantity' => $qty, 'unit_price' => '9500000', 'document_number' => 'NAK-15',
        ]);
    }

    public function test_warehouse_crud_permissions(): void
    {
        $this->actingAs($this->manager)->postJson('/api/v1/warehouses', ['organization_id' => $this->ssc->id, 'name' => 'Ehtiyot ombor', 'code' => 'WH-2'])
            ->assertCreated()->assertJsonPath('data.is_active', true)->assertJsonPath('data.can_manage_stock', true);
        $this->actingAs($this->manager)->postJson('/api/v1/warehouses', ['organization_id' => $this->ssc->id, 'name' => 'X', 'code' => 'WH-2'])->assertJsonValidationErrors('code');
        // Boshqa tashkilotga ombor yaratib bo‘lmaydi
        $this->actingAs($this->manager)->postJson('/api/v1/warehouses', ['organization_id' => $this->organization()->id, 'name' => 'X', 'code' => 'WH-3'])->assertJsonValidationErrors('organization_id');

        $staff = $this->userWithRole('department_staff');
        $this->actingAs($staff)->postJson('/api/v1/warehouses', ['organization_id' => $this->ssc->id, 'name' => 'X', 'code' => 'WH-4'])->assertForbidden();
        $this->actingAs($staff)->getJson('/api/v1/warehouses')->assertForbidden();

        // Qoldiqli omborni o‘chirib bo‘lmaydi
        $this->receipt()->assertCreated();
        $this->actingAs($this->manager)->deleteJson("/api/v1/warehouses/{$this->warehouse->id}")->assertUnprocessable();
    }

    public function test_manual_movements_validation_and_authorization(): void
    {
        $this->receipt('10')->assertCreated()->assertJsonPath('data.balance_after', '10.000')->assertJsonPath('data.type_label', 'Kirim');

        $base = ['warehouse_id' => $this->warehouse->id, 'catalog_item_id' => $this->item->id];
        $this->actingAs($this->manager)->postJson('/api/v1/stock-movements', $base + ['type' => 'issue', 'quantity' => 3])->assertJsonValidationErrors('comment');
        $this->actingAs($this->manager)->postJson('/api/v1/stock-movements', $base + ['type' => 'issue', 'quantity' => 11, 'comment' => 'x'])
            ->assertUnprocessable()->assertJsonPath('code', 'insufficient_stock');
        $this->actingAs($this->manager)->postJson('/api/v1/stock-movements', $base + ['type' => 'adjustment', 'quantity' => 1, 'comment' => 'x'])->assertJsonValidationErrors('direction');
        $this->actingAs($this->manager)->postJson('/api/v1/stock-movements', $base + ['type' => 'issue', 'quantity' => 4, 'comment' => 'IT bo‘limiga'])
            ->assertCreated()->assertJsonPath('data.balance_after', '6.000');
        // Rezerv/initial turlarini qo‘lda yaratib bo‘lmaydi
        $this->actingAs($this->manager)->postJson('/api/v1/stock-movements', $base + ['type' => 'reserve', 'quantity' => 1])->assertJsonValidationErrors('type');

        $otherManager = $this->userWithRole('ssc_warehouse_manager', ['organization_id' => $this->organization(['type' => 'ssc'])->id]);
        $this->actingAs($otherManager)->postJson('/api/v1/stock-movements', $base + ['type' => 'receipt', 'quantity' => 1])->assertForbidden();
        $this->actingAs($this->userWithRole('department_staff'))->postJson('/api/v1/stock-movements', $base + ['type' => 'receipt', 'quantity' => 1])->assertForbidden();
    }

    public function test_balances_movements_scope_filters_and_export(): void
    {
        $this->receipt('5')->assertCreated();
        $empty = CatalogItem::factory()->create(['name' => 'Kreslo']);
        app(StockService::class)->receipt($this->warehouse, $empty, '1', null, $this->manager);
        app(StockService::class)->issue($this->warehouse, $empty, '1', $this->manager);

        $this->actingAs($this->manager)->getJson('/api/v1/stock-balances')->assertOk()->assertJsonCount(2, 'data');
        $this->actingAs($this->manager)->getJson('/api/v1/stock-balances?filter[only_available]=1')->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.available_quantity', '5.000')->assertJsonPath('data.0.total_value', '47500000.00');
        $this->actingAs($this->manager)->getJson('/api/v1/stock-balances?search=NB-001')->assertJsonCount(1, 'data');
        $this->actingAs($this->manager)->getJson('/api/v1/stock-movements?filter[type]=issue')->assertJsonCount(1, 'data');
        $today = now(config('app.display_timezone'))->toDateString();
        $this->actingAs($this->manager)->getJson("/api/v1/stock-movements?filter[date_from]={$today}&filter[date_to]={$today}")->assertJsonCount(3, 'data');
        $this->actingAs($this->manager)->getJson('/api/v1/stock-movements?filter[date_to]=2000-01-01')->assertJsonCount(0, 'data');

        // Boshqa SSC ombor mudiri bu omborni ko‘rmaydi
        $outsider = $this->userWithRole('ssc_warehouse_manager', ['organization_id' => $this->organization(['type' => 'ssc'])->id]);
        $this->actingAs($outsider)->getJson('/api/v1/stock-balances')->assertJsonCount(0, 'data');
        $this->actingAs($outsider)->getJson('/api/v1/stock-movements')->assertJsonCount(0, 'data');
        $this->actingAs($outsider)->getJson("/api/v1/warehouses/{$this->warehouse->id}")->assertForbidden();

        $this->actingAs($this->manager)->get('/api/v1/stock-balances/export')->assertOk()->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->actingAs($this->manager)->get('/api/v1/stock-movements/export?filter[type]=receipt')->assertOk();
        $this->actingAs($this->userWithRole('department_staff'))->getJson('/api/v1/stock-balances')->assertForbidden();
    }

    public function test_department_staff_can_look_up_availability_for_catalog_item(): void
    {
        $this->receipt('8')->assertCreated();
        $staff = $this->userWithRole('department_staff');

        $this->actingAs($staff)->getJson("/api/v1/catalog-items/{$this->item->id}/stock")->assertOk()
            ->assertJsonPath('data.total_available', '8.000')
            ->assertJsonPath('data.warehouses.0.warehouse', 'Markaziy ombor');
        $this->assertNotEmpty($this->actingAs($staff)->getJson('/api/v1/lookups')->json('data.warehouses'));

        $this->actingAs($this->userWithRole([]))->getJson("/api/v1/catalog-items/{$this->item->id}/stock")->assertForbidden();
    }

    public function test_reservation_issue_and_release_via_api(): void
    {
        $this->receipt('10')->assertCreated();
        $requester = $this->userWithRole('department_staff');
        $reservation = app(StockService::class)->reserve($this->warehouse, $this->item, '4', $this->requestItem($this->item, $requester), $requester);

        $this->actingAs($this->manager)->getJson('/api/v1/stock-reservations?filter[status]=active')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.remaining_quantity', '4.000');
        $this->actingAs($requester)->postJson("/api/v1/stock-reservations/{$reservation->id}/issue", ['quantity' => 1])->assertForbidden();
        $this->actingAs($this->manager)->postJson("/api/v1/stock-reservations/{$reservation->id}/issue", ['quantity' => 5])->assertUnprocessable();
        $this->actingAs($this->manager)->postJson("/api/v1/stock-reservations/{$reservation->id}/issue", ['quantity' => 1, 'comment' => 'Berildi'])
            ->assertOk()->assertJsonPath('data.type', 'issue_reserved')->assertJsonPath('data.balance_after', '9.000');

        $this->actingAs($this->manager)->postJson("/api/v1/stock-reservations/{$reservation->id}/release")->assertJsonValidationErrors('comment');
        $this->actingAs($this->manager)->postJson("/api/v1/stock-reservations/{$reservation->id}/release", ['comment' => 'Kerak emas'])->assertOk();
        $this->actingAs($this->manager)->getJson('/api/v1/stock-balances')->assertJsonPath('data.0.reserved_quantity', '0.000')->assertJsonPath('data.0.quantity', '9.000');
    }

    public function test_initial_stock_import_with_duplicates(): void
    {
        Storage::fake('local');
        CatalogItem::factory()->create(['code' => 'PR-001', 'name' => 'Printer']);
        CatalogItem::factory()->create(['code' => 'OLD-1', 'is_active' => false]);
        $this->receipt('2')->assertCreated();

        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Katalog kodi', 'Nomi (ma’lumot uchun)', 'Miqdor', 'Narx', 'Izoh'],
            ['NB-001', 'Noutbuk', 3, 9000000, null],     // 2: omborda bor → takroriy
            ['PR-001', 'Printer', 4, '2500000,50', null], // 3: to‘g‘ri
            ['XX-1', null, 1, null, null],               // 4: kod topilmadi
            ['OLD-1', null, 1, null, null],              // 5: nofaol
            ['PR-001', null, 1, null, null],             // 6: fayl ichida takroriy
            [null, 'Kodsiz', 1, null, null],             // 7: kod majburiy
        ], null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'stk').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        $staff = $this->userWithRole('department_staff');
        $this->actingAs($staff)->post('/api/v1/imports', ['type' => 'stock_balances', 'target_id' => $this->warehouse->id, 'file' => new UploadedFile($path, 'q.xlsx', null, null, true)])->assertForbidden();

        $batch = $this->actingAs($this->manager)->post('/api/v1/imports', ['type' => 'stock_balances', 'target_id' => $this->warehouse->id, 'file' => new UploadedFile($path, 'q.xlsx', null, null, true)])
            ->assertCreated()->json('data');
        $this->assertSame([1, 3, 2], [$batch['valid_rows'], $batch['error_rows'], $batch['duplicate_rows']]);

        $this->actingAs($this->manager)->postJson("/api/v1/imports/{$batch['id']}/confirm", ['accept_partial' => true, 'duplicate_strategy' => 'skip', 'row_overrides' => ['2' => 'import']])
            ->assertOk()->assertJsonPath('data.imported_rows', 2);

        $balances = collect($this->actingAs($this->manager)->getJson('/api/v1/stock-balances')->json('data'))->keyBy('catalog_item.code');
        $this->assertSame('5.000', $balances['NB-001']['quantity']);
        $this->assertSame('4.000', $balances['PR-001']['quantity']);
        $this->assertSame('2500000.50', $balances['PR-001']['last_unit_price']);
        $this->actingAs($this->manager)->getJson('/api/v1/stock-movements?filter[type]=initial')->assertJsonCount(2, 'data')->assertJsonPath('data.0.document_number', 'IMPORT-'.$batch['id']);
    }
}
