<?php

namespace Tests\Feature\AnnualPlan;

use App\Models\AnnualPlan;
use App\Models\CatalogItem;
use App\Models\Department;
use App\Models\Organization;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

/** Talabnoma eksporti bo‘limlarning o‘z shaklida («Годовые МТР заявки», «Годовые заявки по Услугам»). */
class AnnualPlanExportTest extends TestCase
{
    private Organization $org;

    private Department $dept;

    private User $staff;

    private AnnualPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->org = $this->organization(['name' => 'Sinov tashkiloti']);
        $this->dept = $this->department($this->org, ['name' => 'Axborot texnologiyalari bo‘limi']);
        $this->staff = $this->userWithRole('department_staff', ['organization_id' => $this->org->id, 'department_id' => $this->dept->id]);
        $this->plan = AnnualPlan::factory()->create(['department_id' => $this->dept->id, 'created_by' => $this->staff->id, 'year' => 2027, 'currency' => 'UZS']);

        foreach ([
            ['name' => 'Monitor', 'type' => 'goods', 'unit_id' => $this->unitId('PCS'), 'specifications' => '27", IPS', 'quantity' => '4', 'unit_price' => '3000000',
                'q1_quantity' => '1', 'q2_quantity' => '1', 'q3_quantity' => '1', 'q4_quantity' => '1', 'object_name' => 'Bosh bino', 'note' => 'I chorakdan',
                'contract_number' => 'SH-12', 'executed_before_quantity' => '1'],
            ['name' => 'Kabel', 'type' => 'goods', 'unit_id' => $this->unitId('MTR'), 'quantity' => '100', 'unit_price' => '9000',
                'justification' => 'Tarmoqni kengaytirish', 'expected_month' => 3],
            ['name' => 'Internet xizmati', 'type' => 'service', 'unit_id' => $this->unitId('SRV'), 'quantity' => '1', 'unit_price' => '180000000',
                'execution_method' => 'local', 'executed_before_amount' => '60000000', 'object_name' => 'Filiallar', 'justification' => 'Aloqa'],
            ['name' => 'Ijara', 'type' => 'service', 'unit_id' => $this->unitId('MONTH'), 'quantity' => '12', 'unit_price' => '5000000'],
        ] as $item) {
            $this->actingAs($this->staff)->postJson("/api/v1/annual-plans/{$this->plan->id}/items", $item)->assertCreated();
        }
    }

    private function unitId(string $code): int
    {
        return Unit::query()->where('code', $code)->value('id');
    }

    private function export(string $variant, ?User $user = null): TestResponse
    {
        return $this->actingAs($user ?? $this->staff)->get("/api/v1/annual-plans/{$this->plan->id}/export?variant={$variant}");
    }

    private function load(TestResponse $response): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'exp').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $spreadsheet = IOFactory::load($path);
        unlink($path);

        return $spreadsheet;
    }

    private function assertCells(array $expected, Spreadsheet $spreadsheet): void
    {
        $sheet = $spreadsheet->getSheet(0);
        foreach ($expected as $cell => $value) {
            $this->assertEquals($value, $sheet->getCell($cell)->getValue(), $cell);
        }
    }

    public function test_mtr_export_uses_the_department_form(): void
    {
        $response = $this->export('mtr')->assertOk();
        $this->assertStringContainsString('talabnoma-2027-mtr-', $response->headers->get('Content-Disposition'));
        $book = $this->load($response);

        $this->assertSame(['МТР', 'Ma’lumot'], $book->getSheetNames());
        $this->assertCells([
            'A1' => 'Годовые МТР заявки', 'D2' => 'Наименование МТР', 'G2' => 'Заявленное Кол-во', 'K2' => '1-квартал', 'K3' => 'Кол-во', 'L3' => 'Сумма',
            'U2' => 'Номер заявки', 'X2' => 'Год',
            // Shaklda yo‘q, lekin bandlarda to‘ldirilgan maydonlar — o‘ngda; katalog bandi yo‘q — «Код» ustuni ham yo‘q
            'Y2' => 'Обоснование', 'Z2' => 'Ожидаемый месяц', 'AA2' => null,
            'A4' => 1, 'B4' => 'Sinov tashkiloti', 'C4' => 'Axborot texnologiyalari bo‘limi', 'D4' => 'Monitor', 'E4' => '27", IPS', 'F4' => 'dona',
            'G4' => 4, 'H4' => 1, 'I4' => 'сум', 'J4' => 3000000, 'K4' => 1, 'L4' => 3000000, 'R4' => 3000000,
            'S4' => 'Bosh bino', 'T4' => 'I chorakdan', 'U4' => null, 'V4' => 'SH-12', 'W4' => 'Годовой', 'X4' => 2027,
            'A5' => 2, 'D5' => 'Kabel', 'F5' => 'm', 'H5' => 0, 'K5' => null, 'Y5' => 'Tarmoqni kengaytirish', 'Z5' => 3,
            'D6' => null, // xizmatlar bu faylga tushmaydi
        ], $book);

        $info = collect($book->getSheet(1)->toArray(null, true, false))->mapWithKeys(fn ($r) => [(string) $r[0] => $r[1]]);
        $this->assertSame('2 ta — «Xizmatlar shakli» eksportida', $info['Boshqa shakldagi bandlar']);
        $this->assertEquals(12900000, $info['Shu fayl bo‘yicha summa'] ?? null);
    }

    public function test_services_export_puts_cost_and_execution_method_in_their_columns(): void
    {
        $book = $this->load($this->export('services')->assertOk());

        $this->assertSame(['Услуги', 'Ma’lumot'], $book->getSheetNames());
        $this->assertCells([
            'A1' => 'Годовые заявки по Услугам', 'D2' => 'Наименование работ, услуг (кроме СМР)', 'H3' => 'Собственными силами', 'Q2' => 'Год',
            'R2' => null, // qo‘shimcha ustunlar faqat bandlarda to‘ldirilgan bo‘lsa chiqadi
            'D4' => 'Internet xizmati', 'E4' => 'сум', 'F4' => 180000000, 'G4' => 60000000, 'H4' => null, 'I4' => 180000000, 'J4' => null,
            'K4' => 'Filiallar', 'L4' => 'Aloqa', 'N4' => null, 'P4' => 'Годовой', 'Q4' => 2027,
            'D5' => 'Ijara', 'F5' => 60000000, 'G5' => 0, 'I5' => null,
            'D6' => null,
        ], $book);
    }

    public function test_exported_forms_can_be_imported_into_another_plan(): void
    {
        $dept = $this->department($this->org);
        $other = $this->userWithRole('department_staff', ['organization_id' => $this->org->id, 'department_id' => $dept->id]);
        $target = AnnualPlan::factory()->create(['department_id' => $dept->id, 'created_by' => $other->id, 'year' => 2027, 'currency' => 'UZS']);

        foreach (['mtr', 'services'] as $variant) {
            $path = tempnam(sys_get_temp_dir(), 'exp').'.xlsx';
            file_put_contents($path, $this->export($variant)->assertOk()->streamedContent());
            $batch = $this->actingAs($other)->post('/api/v1/imports', ['type' => 'annual_plan_items', 'target_id' => $target->id,
                'file' => new UploadedFile($path, "{$variant}.xlsx", null, null, true)])->assertCreated()->json('data');
            $this->assertSame(2, $batch['valid_rows'], $variant);
            $this->actingAs($other)->postJson("/api/v1/imports/{$batch['id']}/confirm", [])->assertOk()->assertJsonPath('data.imported_rows', 2);
        }

        $items = $target->items()->get()->keyBy('name');
        $monitor = $items['Monitor'];
        $this->assertSame(['goods', '4.000', '3000000.00', '27", IPS', 'Bosh bino', 'I chorakdan', 'SH-12', '1.000', '3000000.00'], [
            $monitor->type->value, (string) $monitor->quantity, (string) $monitor->unit_price, $monitor->specifications, $monitor->object_name,
            $monitor->note, $monitor->contract_number, (string) $monitor->executed_before_quantity, (string) $monitor->executed_before_amount,
        ]);
        $this->assertSame(['1.000', '1.000', '1.000', '1.000'], [(string) $monitor->q1_quantity, (string) $monitor->q2_quantity, (string) $monitor->q3_quantity, (string) $monitor->q4_quantity]);
        $this->assertSame($this->unitId('PCS'), $monitor->unit_id);
        $this->assertSame($this->unitId('MTR'), $items['Kabel']->unit_id);
        $this->assertSame(['Tarmoqni kengaytirish', 3], [$items['Kabel']->justification, $items['Kabel']->expected_month]);

        $internet = $items['Internet xizmati'];
        $this->assertSame(['service', '1.000', '180000000.00', 'local', '60000000.00', 'Aloqa'], [
            $internet->type->value, (string) $internet->quantity, (string) $internet->unit_price, $internet->execution_method->value,
            (string) $internet->executed_before_amount, $internet->justification,
        ]);
        // Xizmat shaklida miqdor yo‘q: 12 oy × 5 mln → 1 × 60 mln (summa saqlanadi)
        $this->assertSame(['1.000', '60000000.00'], [(string) $items['Ijara']->quantity, (string) $items['Ijara']->total_amount]);
        $this->assertSame((string) $this->plan->fresh()->total_amount, (string) $target->fresh()->total_amount);
    }

    public function test_catalog_code_column_appears_only_when_items_are_linked_to_the_catalog(): void
    {
        $catalog = CatalogItem::factory()->create(['code' => '00000070633', 'name' => 'Nasos 15 kVt', 'unit_id' => $this->unitId('PCS')]);
        $this->actingAs($this->staff)->postJson("/api/v1/annual-plans/{$this->plan->id}/items", ['catalog_item_id' => $catalog->id, 'quantity' => '2', 'unit_price' => '100'])->assertCreated();

        $sheet = $this->load($this->export('mtr')->assertOk())->getSheet(0);
        $this->assertSame('Код', $sheet->getCell('Y2')->getValue());
        $this->assertSame('00000070633', $sheet->getCell('Y6')->getValue());
        $this->assertSame('Nasos 15 kVt', $sheet->getCell('D6')->getValue());
    }

    public function test_export_variant_is_validated_and_access_is_scoped(): void
    {
        $this->actingAs($this->staff)->getJson("/api/v1/annual-plans/{$this->plan->id}/export?variant=pdf")->assertStatus(422);

        $outsider = $this->userWithRole('department_staff', ['organization_id' => $this->org->id, 'department_id' => $this->department($this->org)->id]);
        $this->export('mtr', $outsider)->assertForbidden();
    }
}
