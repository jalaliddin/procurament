<?php

namespace Tests\Feature\AnnualPlan;

use App\Models\AnnualPlan;
use App\Models\AnnualPlanItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\Purchasing\LimitService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Bo‘limlarning yillik talabnoma shakllari: «Годовые МТР заявки» va «Годовые заявки по Услугам».
 * Fayllar sun’iy ma’lumot bilan, lekin asl shakl tuzilishida (sarlavha qatori, ikki qatorli sarlavha) quriladi.
 */
class AnnualPlanTemplateImportTest extends TestCase
{
    private const MTR_TOP = ['№', 'Подразделение', 'Департамент', 'Наименование МТР', 'Технические данные', 'Ед. Изм.', 'Заявленное Кол-во', 'Исполненное Кол-во',
        'Вид валюты контракта', 'Цена за единицу', '1-квартал', null, '2-квартал', null, '3-квартал', null, '4-квартал', null,
        'На какой объект', 'Примечание', 'Номер заявки', 'Контракт номер', 'Тип заявки', 'Год'];

    private const MTR_SUB = [null, null, null, null, null, null, null, null, null, null, 'Кол-во', 'Сумма', 'Кол-во', 'Сумма', 'Кол-во', 'Сумма', 'Кол-во', 'Сумма'];

    private const SRV_TOP = ['№', 'Подразделение', 'Департамент', 'Наименование работ, услуг (кроме CMP)', 'Вид валюты', 'Ориентировочная стоимость работ, услуг',
        'Исполненная стоимость работ, услуг', 'Возможность проведения работ, услуг', null, null, 'Объект', 'Обоснование', 'Примечание', 'Номер заявки',
        'Контракт номер', 'Тип заявки', 'Год'];

    private const SRV_SUB = [null, null, null, null, null, null, null, 'Собственными силами', 'Местными подрядчиками', 'Привлечение иностранных компаний'];

    private User $staff;

    private AnnualPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $org = $this->organization();
        $dept = $this->department($org);
        $this->staff = $this->userWithRole('department_staff', ['organization_id' => $org->id, 'department_id' => $dept->id]);
        $this->plan = AnnualPlan::factory()->create(['department_id' => $dept->id, 'created_by' => $this->staff->id, 'year' => 2027, 'currency' => 'UZS']);
    }

    private function file(string $title, array $top, array $sub, array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray(array_merge([[$title], $top, $sub], $rows), null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'imp').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'talabnoma.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }

    /** MTR qatori: nomi, xususiyat, birlik, miqdor, bajarilgan, valyuta, narx, choraklar [q1..q4], obyekt, izoh, shartnoma, yil */
    private function mtrRow(int $n, string $name, ?string $spec, string $unit, $qty, $executed, string $currency, $price, array $quarters, ?string $object, ?string $note, $contract, $year): array
    {
        $row = [$n, 'Tashkilot', 'Bo‘lim', $name, $spec, $unit, $qty, $executed, $currency, $price];
        foreach ($quarters as $q) {
            $row[] = $q;
            $row[] = $q === null ? 0 : $q * $price;
        }

        return array_merge($row, [$object, $note, null, $contract, 'Годовой', $year]);
    }

    private function upload(UploadedFile $file)
    {
        return $this->actingAs($this->staff)->post('/api/v1/imports', ['type' => 'annual_plan_items', 'target_id' => $this->plan->id, 'file' => $file]);
    }

    private function rows(int $batchId): array
    {
        return collect($this->actingAs($this->staff)->getJson("/api/v1/imports/{$batchId}/rows?per_page=200")->assertOk()->json('data'))->keyBy('row_number')->all();
    }

    private function unitId(string $code): int
    {
        return Unit::query()->where('code', $code)->value('id');
    }

    public function test_mtr_form_is_recognised_validated_and_imported(): void
    {
        $batch = $this->upload($this->file('Годовые МТР заявки', self::MTR_TOP, self::MTR_SUB, [
            $this->mtrRow(1, 'Telefon apparati', 'Model A, 2 liniya', 'шт.', 5, 0, 'сум', 2500000, [5, null, null, null], 'Bosh bino', '2027 yil I chorak', null, 2027),
            $this->mtrRow(2, 'Telefon apparati', 'Model B, 6 liniya', 'шт.', 4, 1, 'сум', 4000000, [1, 1, 1, 1], 'Filial', null, 1947600046, 2027),
            $this->mtrRow(3, 'Kabel', 'UTP cat6', 'п/м', 100, 0, 'сум', 9000, [30, 30, 30, null], null, null, null, 2027),     // choraklar 90 ≠ 100
            $this->mtrRow(4, 'Server shkafi', '42U', 'к-т', 2, 0, 'сум', 15000000, [null, 2, null, null], null, null, null, 2026), // yil
            $this->mtrRow(5, 'Router', null, 'шт.', 1, 0, 'доллар', 300, [null, null, null, null], null, null, null, 2027),        // valyuta
            $this->mtrRow(6, 'Patch-kord', null, 'м/к', 10, 0, 'сум', 20000, [null, null, null, null], null, null, null, 2027),    // birlik
        ]))->assertCreated()->json('data');

        $this->assertSame(6, $batch['total_rows']);
        $this->assertSame(2, $batch['valid_rows'], 'Nomi bir xil, xususiyati farqli bandlar takroriy hisoblanmasligi kerak');
        $this->assertSame(4, $batch['error_rows']);
        $this->assertSame(0, $batch['duplicate_rows']);

        $rows = $this->rows($batch['id']);
        $this->assertSame([4, 5], array_keys(array_filter($rows, fn ($r) => $r['status'] === 'valid')), 'Ma’lumot 4-qatordan boshlanadi');
        $this->assertSame('q1_quantity', $rows[6]['errors'][0]['field']);
        $this->assertStringContainsString('90', $rows[6]['errors'][0]['message']);
        $this->assertSame('year', $rows[7]['errors'][0]['field']);
        $this->assertSame('currency', $rows[8]['errors'][0]['field']);
        $this->assertSame('unit', $rows[9]['errors'][0]['field']);
        $this->assertSame($this->unitId('PCS'), $rows[4]['values']['unit_id']);
        $this->assertSame(0, $this->plan->items()->count());

        $this->actingAs($this->staff)->postJson("/api/v1/imports/{$batch['id']}/confirm", ['accept_partial' => true])->assertOk()->assertJsonPath('data.imported_rows', 2);

        $items = $this->plan->items()->orderBy('line_no')->get();
        $this->assertCount(2, $items);
        [$first, $second] = $items;
        $this->assertSame('goods', $first->type->value);
        $this->assertSame('Model A, 2 liniya', $first->specifications);
        $this->assertSame('5.000', (string) $first->q1_quantity);
        $this->assertNull($first->q2_quantity);
        $this->assertSame('Bosh bino', $first->object_name);
        $this->assertSame('2027 yil I chorak', $first->note);
        $this->assertSame('12500000.00', (string) $first->total_amount);
        $this->assertSame(['1.000', '1.000', '1.000', '1.000'], array_map(fn ($k) => (string) $second->{$k}, AnnualPlanItem::QUARTERS));
        $this->assertSame('1947600046', $second->contract_number);
        $this->assertSame('1.000', (string) $second->executed_before_quantity);
        $this->assertSame('4000000.00', (string) $second->executed_before_amount);

        $this->actingAs($this->staff)->getJson("/api/v1/annual-plans/{$this->plan->id}/items")->assertOk()
            ->assertJsonPath('data.1.q4_quantity', '1.000')
            ->assertJsonPath('data.1.executed_before_quantity', '1.000')
            ->assertJsonPath('data.1.used_quantity', '1.000');
    }

    public function test_services_form_becomes_one_service_unit_with_execution_method(): void
    {
        $batch = $this->upload($this->file('Годовые заявки по Услугам', self::SRV_TOP, self::SRV_SUB, [
            [1, 'Tashkilot', 'Bo‘lim', 'Internet xizmati', 'сум', 180000000, 119047320, null, '180 000 000,0', null, 'Bosh bino va filiallar', null, '1-4 choraklar', null, '09/1760', 'Годовой', 2027],
            [2, 'Tashkilot', 'Bo‘lim', 'Tozalash xizmati', 'сум', 50000000, 0, 'x', '50 000 000', null, null, null, null, null, null, 'Годовой', 2027],
            [3, 'Tashkilot', 'Bo‘lim', 'Qo‘riqlash', 'сум', 'kelishiladi', null, null, null, null, null, null, null, null, null, 'Годовой', 2027],
            [4, 'Tashkilot', 'Bo‘lim', 'Dasturiy ta’minot', 'сум', 30000000, null, null, null, 0, null, 'Litsenziya muddati tugaydi', null, null, null, 'Годовой', 2027],
        ]))->assertCreated()->json('data');

        $rows = $this->rows($batch['id']);
        $this->assertSame('valid', $rows[4]['status']);
        $this->assertSame('execution_own', $rows[5]['errors'][0]['field']);
        $this->assertSame('estimated_cost', $rows[6]['errors'][0]['field']);
        $this->assertSame('valid', $rows[7]['status'], 'Qiymati 0 bo‘lgan usul ustuni belgilanmagan hisoblanadi');

        $values = $rows[4]['values'];
        $this->assertSame('service', $values['type']);
        $this->assertSame('1.000', $values['quantity']);
        $this->assertSame($this->unitId('SRV'), $values['unit_id']);
        $this->assertSame('180000000.00', $values['unit_price']);
        $this->assertSame('local', $values['execution_method']);
        $this->assertSame('119047320.00', $values['executed_before_amount']);
        $this->assertSame('0.000', $values['executed_before_quantity']);
        $this->assertNull($rows[7]['values']['execution_method']);

        $this->actingAs($this->staff)->postJson("/api/v1/imports/{$batch['id']}/confirm", ['accept_partial' => true])->assertOk();
        $item = $this->plan->items()->where('name', 'Internet xizmati')->firstOrFail();
        $this->assertSame('local', $item->execution_method->value);
        $this->assertSame('Bosh bino va filiallar', $item->object_name);
        $this->assertSame('09/1760', $item->contract_number);
        $this->assertSame('Litsenziya muddati tugaydi', $this->plan->items()->where('name', 'Dasturiy ta’minot')->value('justification'));
    }

    public function test_downloaded_templates_match_the_forms_and_can_be_imported_back(): void
    {
        foreach (['mtr' => ['D2' => 'Наименование МТР', 'K2' => '1-квартал', 'K3' => 'Кол-во', 'L3' => 'Сумма', 'X2' => 'Год'],
            'services' => ['D2' => 'Наименование работ, услуг (кроме СМР)', 'H3' => 'Собственными силами', 'J3' => 'Привлечение иностранных компаний', 'Q2' => 'Год']] as $variant => $cells) {
            $response = $this->actingAs($this->staff)->get("/api/v1/annual-plans/import-template?variant={$variant}")->assertOk();
            $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
            file_put_contents($path, $response->streamedContent());
            $spreadsheet = IOFactory::load($path);
            $sheet = $spreadsheet->getSheet(0);
            foreach ($cells as $cell => $label) {
                $this->assertSame($label, $sheet->getCell($cell)->getValue(), "{$variant}: {$cell}");
            }

            // Shablonni to‘ldirib qayta yuklash — sarlavhalar tanilishi kerak
            $sheet->fromArray($variant === 'mtr'
                ? [1, null, null, 'Monitor', '27"', 'шт', 3, null, 'сум', 3000000, 3, 9000000, null, null, null, null, null, null, null, null, null, null, null, 2027]
                : [1, null, null, 'Ta’mirlash', 'сум', 25000000, null, 25000000, null, null, null, null, null, null, null, null, 2027], null, 'A4', true);
            (new Xlsx($spreadsheet))->save($path);
            $batch = $this->upload(new UploadedFile($path, "{$variant}.xlsx", null, null, true))->assertCreated()->json('data');
            $this->assertSame(1, $batch['valid_rows'], $variant);
            unlink($path);
        }
    }

    public function test_quarters_must_add_up_when_editing_an_item(): void
    {
        $payload = ['name' => 'Monitor', 'type' => 'goods', 'unit_id' => $this->unitId('PCS'), 'quantity' => '4', 'unit_price' => '100',
            'q1_quantity' => '1', 'q2_quantity' => '1'];
        $this->actingAs($this->staff)->postJson("/api/v1/annual-plans/{$this->plan->id}/items", $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('q1_quantity');

        $this->actingAs($this->staff)->postJson("/api/v1/annual-plans/{$this->plan->id}/items", $payload + ['q3_quantity' => '2', 'object_name' => 'Ombor', 'execution_method' => 'own'])
            ->assertCreated()->assertJsonPath('data.q3_quantity', '2.000')->assertJsonPath('data.execution_method_label', 'O‘z kuchi bilan');
    }

    public function test_executed_before_quantity_reduces_the_remaining_limit(): void
    {
        $item = $this->plan->items()->create(['line_no' => 1, 'name' => 'Monitor', 'type' => 'goods', 'unit_id' => $this->unitId('PCS'),
            'quantity' => 10, 'unit_price' => 100, 'total_amount' => 1000, 'approved_quantity' => 10, 'approved_unit_price' => 100, 'approved_amount' => 1000,
            'executed_before_quantity' => 3, 'executed_before_amount' => 300]);

        $limits = app(LimitService::class);
        $ok = $limits->check([['annual_plan_item_id' => $item->id, 'quantity' => '7', 'total_amount' => '700']]);
        $this->assertFalse($ok['exceeds']);
        $this->assertSame('3.000', $ok['items'][$item->id]['used_quantity']);

        $over = $limits->check([['annual_plan_item_id' => $item->id, 'quantity' => '8', 'total_amount' => '800']]);
        $this->assertTrue($over['exceeds']);
    }
}
