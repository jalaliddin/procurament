<?php

namespace Tests\Feature\AnnualPlan;

use App\Jobs\ProcessImportBatch;
use App\Models\AnnualPlan;
use App\Models\CatalogItem;
use App\Models\ImportBatch;
use App\Models\Unit;
use App\Models\User;
use App\Services\Import\ImportService;
use App\Services\Import\SpreadsheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class AnnualPlanImportTest extends TestCase
{
    private const HEADERS = ['Katalog kodi', 'Nomi', 'Turi', 'Kategoriya kodi', 'O‘lchov birligi', 'Texnik xususiyatlar', 'Miqdor', 'Narx', 'Kutilayotgan oy', 'Asoslash'];

    private User $staff;

    private AnnualPlan $plan;

    private Unit $unit;

    private CatalogItem $laptop;

    private CatalogItem $printer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $org = $this->organization();
        $dept = $this->department($org);
        $this->staff = $this->userWithRole('department_staff', ['organization_id' => $org->id, 'department_id' => $dept->id]);
        $this->plan = AnnualPlan::factory()->create(['department_id' => $dept->id, 'created_by' => $this->staff->id]);
        $this->unit = Unit::factory()->create(['name' => 'Dona', 'short_name' => 'dona', 'code' => '796']);
        $this->laptop = CatalogItem::factory()->create(['code' => 'NB-001', 'name' => 'Noutbuk', 'unit_id' => $this->unit->id]);
        $this->printer = CatalogItem::factory()->create(['code' => 'PR-001', 'name' => 'Printer', 'unit_id' => $this->unit->id]);
    }

    private function xlsx(array $rows, ?array $headers = null, array $titleRows = []): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(array_merge($titleRows, [$headers ?? self::HEADERS], $rows), null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'bandlar.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    private function upload(UploadedFile $file, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->staff)->post('/api/v1/imports', ['type' => 'annual_plan_items', 'target_id' => $this->plan->id, 'file' => $file]);
    }

    private function rows(int $batchId): array
    {
        return collect($this->actingAs($this->staff)->getJson("/api/v1/imports/{$batchId}/rows?per_page=200")->assertOk()->json('data'))->keyBy('row_number')->all();
    }

    public function test_template_contains_expected_headers(): void
    {
        $response = $this->actingAs($this->staff)->get('/api/v1/annual-plans/import-template')->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        file_put_contents($path, $response->streamedContent());
        $headers = IOFactory::load($path)->getSheet(0)->rangeToArray('A1:J1')[0];
        unlink($path);
        $this->assertSame(self::HEADERS, $headers);
    }

    public function test_preview_reports_row_errors_with_row_numbers_and_writes_nothing(): void
    {
        $batch = $this->upload($this->xlsx([
            ['NB-001', null, null, null, null, 'i7, 16GB', 5, 9500000, 3, 'Eskirgan texnika'],   // 2: to‘g‘ri
            [null, 'Stol', 'TMB', null, 'dona', null, 'abc', 100000, null, null],                // 3: miqdor matn
            [null, 'Kreslo', null, null, null, null, 2, 50000, null, null],                       // 4: birlik yo‘q
            [null, 'Shkaf', 'Mebel', null, 'litr', null, 1, -5, 13, null],                        // 5: tur, birlik, narx, oy
            ['XX-999', null, null, null, null, null, 1, 1, null, null],                            // 6: katalog kodi yo‘q
            [null, null, null, null, null, null, null, null, null, null],                         // 7: bo‘sh — tashlanadi
            [null, 'Qog‘oz', 'Xizmat', null, '796', null, '1 200,5', '1 000,25', 'Mart', null],   // 8: to‘g‘ri (format)
        ]))->assertCreated()->json('data');

        $this->assertSame(6, $batch['total_rows']);
        $this->assertSame(2, $batch['valid_rows']);
        $this->assertSame(4, $batch['error_rows']);
        $this->assertSame('previewed', $batch['status']);

        $rows = $this->rows($batch['id']);
        $this->assertSame('valid', $rows[2]['status']);
        $this->assertSame('invalid', $rows[3]['status']);
        $this->assertSame('quantity', $rows[3]['errors'][0]['field']);
        $this->assertSame('unit', $rows[4]['errors'][0]['field']);
        $this->assertEqualsCanonicalizing(['type', 'unit', 'unit_price', 'expected_month'], array_column($rows[5]['errors'], 'field'));
        $this->assertSame('catalog_code', $rows[6]['errors'][0]['field']);
        $this->assertArrayNotHasKey(7, $rows);
        $this->assertSame('1200.500', $rows[8]['values']['quantity']);
        $this->assertSame('1000.25', $rows[8]['values']['unit_price']);
        $this->assertSame(3, $rows[8]['values']['expected_month']);
        $this->assertSame('service', $rows[8]['values']['type']);

        // Preview talabnomaga hech narsa yozmaydi
        $this->assertSame(0, $this->plan->items()->count());
    }

    public function test_duplicates_within_file_and_against_existing_items(): void
    {
        $this->plan->items()->create(['line_no' => 1, 'catalog_item_id' => $this->laptop->id, 'name' => 'Noutbuk', 'type' => 'goods', 'unit_id' => $this->unit->id, 'quantity' => 1, 'unit_price' => 1, 'total_amount' => 1]);

        $batch = $this->upload($this->xlsx([
            ['NB-001', null, null, null, null, null, 2, 100, null, null],     // 2: mavjud band bilan takroriy
            ['PR-001', null, null, null, null, null, 1, 100, null, null],     // 3: to‘g‘ri
            ['pr-001', null, null, null, null, null, 4, 100, null, null],     // 4: 3-qator bilan takroriy (registr farqi)
            [null, 'Stol', null, null, 'dona', null, 1, 100, null, null],     // 5: to‘g‘ri
            [null, ' stol ', null, null, 'Dona', null, 1, 100, null, null],   // 6: 5-qator bilan takroriy
        ]))->assertCreated()->json('data');

        $this->assertSame(2, $batch['valid_rows']);
        $this->assertSame(3, $batch['duplicate_rows']);
        $rows = $this->rows($batch['id']);
        $this->assertStringContainsString('1-bandi', $rows[2]['message']);
        $this->assertStringContainsString('3-qator', $rows[4]['message']);
        $this->assertStringContainsString('5-qator', $rows[6]['message']);
    }

    public function test_confirm_skip_import_strategies_and_row_overrides(): void
    {
        $file = fn () => $this->xlsx([
            ['PR-001', null, null, null, null, null, 1, '100.10', null, null],
            ['PR-001', null, null, null, null, null, 2, '100.10', null, null],
            [null, 'Stol', null, null, 'dona', null, 3, 1000, null, null],
        ]);

        // skip: takroriy o‘tkazib yuboriladi
        $batch = $this->upload($file())->json('data');
        $this->actingAs($this->staff)->postJson("/api/v1/imports/{$batch['id']}/confirm", ['duplicate_strategy' => 'skip'])
            ->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.imported_rows', 2)->assertJsonPath('data.skipped_rows', 1);
        $this->assertSame(2, $this->plan->items()->count());
        $this->assertSame('3100.10', (string) $this->plan->fresh()->total_amount);
        $this->assertSame([1, 2], $this->plan->items()->pluck('line_no')->all());

        // Ikkinchi marta: hammasi takroriy; import strategiyasi + bitta qatorni override bilan o‘tkazib yuborish
        $batch = $this->upload($file())->json('data');
        $this->assertSame(3, $batch['duplicate_rows']);
        $this->actingAs($this->staff)->postJson("/api/v1/imports/{$batch['id']}/confirm", ['duplicate_strategy' => 'import', 'row_overrides' => ['4' => 'skip']])
            ->assertOk()->assertJsonPath('data.imported_rows', 2)->assertJsonPath('data.skipped_rows', 1);
        $this->assertSame(4, $this->plan->items()->count());
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'annual_plan', 'subject_id' => $this->plan->id, 'action' => 'annual_plan.imported']);

        // Takroriy tasdiq — rad etiladi
        $this->actingAs($this->staff)->postJson("/api/v1/imports/{$batch['id']}/confirm")->assertUnprocessable();
    }

    public function test_confirm_with_errors_requires_explicit_partial_acceptance(): void
    {
        $batch = $this->upload($this->xlsx([
            ['PR-001', null, null, null, null, null, 1, 100, null, null],
            [null, 'Stol', null, null, null, null, 'x', 100, null, null],
        ]))->json('data');

        $this->actingAs($this->staff)->postJson("/api/v1/imports/{$batch['id']}/confirm")->assertUnprocessable()->assertJsonPath('code', 'has_errors');
        $this->assertSame(0, $this->plan->items()->count());

        $this->actingAs($this->staff)->postJson("/api/v1/imports/{$batch['id']}/confirm", ['accept_partial' => true])
            ->assertOk()->assertJsonPath('data.imported_rows', 1)->assertJsonPath('data.skipped_rows', 0)->assertJsonPath('data.error_rows', 1);
        $this->assertSame(1, $this->plan->items()->count());
    }

    public function test_file_level_errors_are_rejected_without_creating_batch(): void
    {
        // Majburiy ustunlar yo‘q
        $this->upload($this->xlsx([['a', 'b']], ['Ustun1', 'Ustun2', 'Nomi', 'Turi']))
            ->assertUnprocessable()->assertJsonPath('code', 'invalid_file');
        // Faqat sarlavha — ma’lumot yo‘q
        $this->upload($this->xlsx([]))->assertUnprocessable()->assertJsonPath('code', 'empty_file');
        // Excel bo‘lmagan fayl
        $this->upload(UploadedFile::fake()->createWithContent('bandlar.csv', "a,b\n1,2"))->assertUnprocessable()->assertJsonValidationErrors('file');
        // Buzilgan .xlsx
        $this->upload(UploadedFile::fake()->createWithContent('buzuq.xlsx', 'not a zip'))->assertUnprocessable();

        $this->assertSame(0, ImportBatch::query()->count());
    }

    public function test_header_row_can_be_below_title_and_columns_reordered(): void
    {
        $batch = $this->upload($this->xlsx(
            [[1000, 2, 'PR-001']],
            ['Narx', 'Miqdor', 'Katalog kodi'],
            [['IT bo‘limi talabnomasi'], [null]],
        ))->assertCreated()->json('data');

        $this->assertSame(1, $batch['valid_rows']);
        $this->assertSame(4, array_key_first($this->rows($batch['id'])));
    }

    public function test_large_import_is_processed_by_queue(): void
    {
        config(['procurement.imports.sync_row_limit' => 2]);
        Queue::fake();

        $batch = $this->upload($this->xlsx([
            [null, 'A', null, null, 'dona', null, 1, 1, null, null],
            [null, 'B', null, null, 'dona', null, 1, 1, null, null],
            [null, 'C', null, null, 'dona', null, 1, 1, null, null],
        ]))->json('data');

        $this->actingAs($this->staff)->postJson("/api/v1/imports/{$batch['id']}/confirm")->assertOk()->assertJsonPath('data.status', 'queued');
        Queue::assertPushedOn('imports', ProcessImportBatch::class);
        $this->assertSame(0, $this->plan->items()->count());

        (new ProcessImportBatch($batch['id']))->handle(app(ImportService::class));
        $this->assertSame('completed', ImportBatch::find($batch['id'])->status);
        $this->assertSame(3, $this->plan->items()->count());
    }

    public function test_import_fails_atomically_if_plan_was_submitted_meanwhile(): void
    {
        $batch = $this->upload($this->xlsx([[null, 'A', null, null, 'dona', null, 1, 1, null, null]]))->json('data');
        $this->plan->update(['status' => 'submitted']);

        $this->actingAs($this->staff)->postJson("/api/v1/imports/{$batch['id']}/confirm")->assertForbidden();
        $this->assertSame(0, $this->plan->items()->count());
    }

    public function test_access_control_for_batches(): void
    {
        $batch = $this->upload($this->xlsx([[null, 'A', null, null, 'dona', null, 1, 1, null, null]]))->json('data');

        $colleague = $this->userWithRole('department_head', ['organization_id' => $this->staff->organization_id, 'department_id' => $this->staff->department_id]);
        $this->actingAs($colleague)->getJson("/api/v1/imports/{$batch['id']}")->assertOk()->assertJsonPath('data.can_manage', false);
        $this->actingAs($colleague)->postJson("/api/v1/imports/{$batch['id']}/confirm")->assertForbidden();
        $this->actingAs($colleague)->getJson("/api/v1/imports?filter[type]=annual_plan_items&filter[target_id]={$this->plan->id}")->assertOk()->assertJsonCount(1, 'data');

        $outsider = $this->userWithRole('department_staff', ['organization_id' => $this->organization()->id]);
        $this->actingAs($outsider)->getJson("/api/v1/imports/{$batch['id']}")->assertForbidden();
        $this->actingAs($outsider)->get("/api/v1/imports/{$batch['id']}/file")->assertForbidden();
        $this->actingAs($outsider)->getJson("/api/v1/imports?filter[type]=annual_plan_items&filter[target_id]={$this->plan->id}")->assertOk()->assertJsonCount(0, 'data');
        $this->upload($this->xlsx([[null, 'A', null, null, 'dona', null, 1, 1, null, null]]), $outsider)->assertForbidden();

        $this->actingAs($this->staff)->postJson("/api/v1/imports/{$batch['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->actingAs($this->staff)->get("/api/v1/imports/{$batch['id']}/file")->assertOk();
    }

    public function test_number_parsing(): void
    {
        $this->assertSame('1200000.50', SpreadsheetReader::number('1 200 000,50'));
        $this->assertSame('1200000.50', SpreadsheetReader::number('1,200,000.50'));
        $this->assertSame('1200000.50', SpreadsheetReader::number('1.200.000,50'));
        $this->assertSame('0.1', SpreadsheetReader::number(0.1));
        $this->assertSame('15', SpreadsheetReader::number(15));
        $this->assertNull(SpreadsheetReader::number('12a'));
        $this->assertSame(2, SpreadsheetReader::decimals('10.250'));
    }
}
