<?php

namespace Tests\Feature\Reports;

use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\ProcurementAssignment;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\StockService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Concerns\PurchasingFixtures;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use PurchasingFixtures;

    private const ALL = [
        'annual-plans', 'by-organization', 'by-category', 'purchase-register', 'by-status',
        'ssc-procurement', 'overdue', 'stock', 'planned-vs-completed',
    ];

    private int $year;

    private User $auditor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPurchasing();
        Storage::fake('local');
        $this->year = (int) CarbonImmutable::now(config('app.display_timezone'))->year;
        $this->auditor = $this->userWithRole('auditor', ['organization_id' => $this->org->id]);
    }

    public function test_report_list_depends_on_permissions(): void
    {
        $keys = fn (User $u) => collect($this->actingAs($u)->getJson('/api/v1/reports')->assertOk()->json('data'))->pluck('key')->all();

        $this->assertSame(self::ALL, $keys($this->auditor));
        $this->assertNotContains('stock', $keys($this->head), 'Bo‘lim boshlig‘ida stock.view yo‘q');
        $this->assertContains('purchase-register', $keys($this->head));
        $this->assertSame(['by-organization', 'by-category', 'purchase-register', 'by-status', 'ssc-procurement', 'overdue', 'stock'], $keys($this->sscUser));

        $this->actingAs($this->staff)->getJson('/api/v1/reports')->assertForbidden();
        $this->actingAs($this->head)->getJson('/api/v1/reports/stock')->assertForbidden();
        $this->actingAs($this->head)->getJson('/api/v1/reports/stock?year=abc')->assertForbidden();
        $this->actingAs($this->auditor)->getJson('/api/v1/reports/unknown')->assertNotFound();
    }

    public function test_register_respects_scope_and_computes_totals(): void
    {
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $otherPlan = $this->approvedPlan([['5', '200.00']], $this->otherDept);
        $otherPlan->update(['year' => $this->year]);
        $mine = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);
        $this->act($this->staff, $mine, 'submit')->assertOk();
        $other = $this->makeRequest($otherPlan, [[$this->planItem($otherPlan), '3']], $this->otherHead);
        $this->act($this->otherHead, $other, 'submit')->assertOk();

        $head = $this->report($this->head, 'purchase-register')->assertOk()
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.rows.0.number', $mine->number)
            ->assertJsonPath('data.rows.0.url', "/purchase-requests/{$mine->id}")
            ->assertJsonPath('data.totals.total_amount', '2000.00');
        $this->assertSame('badge', collect($head->json('data.columns'))->firstWhere('key', 'status')['type']);

        $this->report($this->management, 'purchase-register')
            ->assertJsonPath('data.meta.total', 2)
            ->assertJsonPath('data.totals.total_amount', '2600.00');
        $this->report($this->management, 'purchase-register', ['per_page' => 1, 'page' => 2])
            ->assertJsonCount(1, 'data.rows')
            ->assertJsonPath('data.meta.last_page', 2)
            ->assertJsonPath('data.totals.total_amount', '2600.00');
        $this->report($this->management, 'purchase-register', ['year' => $this->year - 1])->assertJsonPath('data.meta.total', 0);
        $this->report($this->management, 'purchase-register', ['date_from' => '2020-02-01', 'date_to' => '2020-01-01'])->assertUnprocessable();

        // Tashkilotlar kesimida va statuslar — bo‘lim boshlig‘i uchun faqat o‘z bo‘limi
        $this->report($this->head, 'by-organization')
            ->assertJsonPath('data.rows.0.plan_amount', '10000.00')
            ->assertJsonPath('data.rows.0.request_amount', '2000.00');
        $this->report($this->head, 'by-status')
            ->assertJsonPath('data.rows.0.count', 1)->assertJsonPath('data.totals.count', 1)->assertJsonPath('data.totals.share', '100.0');
        $this->report($this->head, 'planned-vs-completed')
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.rows.0.planned_amount', '10000.00')
            ->assertJsonPath('data.rows.0.requested_amount', '2000.00')
            ->assertJsonPath('data.rows.0.remaining_amount', '8000.00')
            ->assertJsonPath('data.rows.0.completion_percent', '0.0');
        $this->report($this->head, 'annual-plans')
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.rows.0.used_amount', '2000.00')
            ->assertJsonPath('data.rows.0.used_percent', '20.0');

        // Tizimdan oldin bajarilgan qism (talabnoma shaklidagi «Исполненное») foydalanishga qo‘shiladi
        $this->planItem($plan)->update(['executed_before_quantity' => 1, 'executed_before_amount' => 1000]);
        $this->report($this->head, 'planned-vs-completed')
            ->assertJsonPath('data.rows.0.executed_before_amount', '1000.00')
            ->assertJsonPath('data.rows.0.remaining_amount', '7000.00')
            ->assertJsonPath('data.rows.0.completion_percent', '10.0');
        $this->report($this->head, 'annual-plans')->assertJsonPath('data.rows.0.used_amount', '3000.00');
    }

    public function test_exports_produce_files_with_scoped_rows_and_are_audited(): void
    {
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $otherPlan = $this->approvedPlan([['5', '200.00']], $this->otherDept);
        $otherPlan->update(['year' => $this->year]);
        $mine = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);
        $this->act($this->staff, $mine, 'submit')->assertOk();
        $other = $this->makeRequest($otherPlan, [[$this->planItem($otherPlan), '3']], $this->otherHead);
        $this->act($this->otherHead, $other, 'submit')->assertOk();

        // Bo‘lim boshlig‘ida reports.export yo‘q
        $this->actingAs($this->head)->get("/api/v1/reports/purchase-register/export?format=xlsx&year={$this->year}")->assertForbidden();
        $this->actingAs($this->management)->getJson("/api/v1/reports/purchase-register/export?format=csv&year={$this->year}")->assertUnprocessable();

        $response = $this->actingAs($this->management)->get("/api/v1/reports/purchase-register/export?format=xlsx&year={$this->year}&department_id={$this->dept->id}");
        $response->assertOk()->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $path = tempnam(sys_get_temp_dir(), 'rep').'.xlsx';
        file_put_contents($path, $response->streamedContent());
        $sheet = IOFactory::load($path)->getActiveSheet()->toArray();
        @unlink($path);
        $this->assertSame('Xarid so‘rovlari reyestri', $sheet[0][0]);
        $this->assertStringContainsString('IT bo‘limi', $sheet[1][0]);
        $flat = collect($sheet)->flatten()->filter()->implode('|');
        $this->assertStringContainsString($mine->number, $flat);
        $this->assertStringNotContainsString($other->number, $flat);
        $this->assertStringContainsString('Jami', $flat);

        $pdf = $this->actingAs($this->management)->get("/api/v1/reports/by-status/export?format=pdf&year={$this->year}");
        $pdf->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $logs = ActivityLog::query()->where('action', 'report.exported')->orderBy('id')->get();
        $this->assertCount(2, $logs);
        $this->assertEquals(['report' => 'purchase-register', 'format' => 'xlsx', 'rows' => 1], array_intersect_key($logs[0]->properties, array_flip(['report', 'format', 'rows'])));
        $this->assertSame($this->management->id, $logs[0]->causer_id);
    }

    public function test_every_report_renders_and_exports_for_auditor(): void
    {
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);
        foreach ([[$this->staff, 'submit'], [$this->head, 'approve'], [$this->procurement, 'approve'], [$this->procurement, 'send_to_management'], [$this->management, 'approve']] as [$user, $action]) {
            $this->act($user, $request, $action)->assertOk();
        }
        $assignment = ProcurementAssignment::query()->where('purchase_request_id', $request->id)->firstOrFail();
        $assignment->update(['due_date' => CarbonImmutable::now(config('app.display_timezone'))->subDays(5)->toDateString()]);

        $warehouse = Warehouse::factory()->create(['organization_id' => $this->ssc->id]);
        app(StockService::class)->receipt($warehouse, $this->laptop, '10', '1200.00', $this->sscUser);
        app(StockService::class)->issue($warehouse, $this->laptop, '3', $this->sscUser);

        foreach (self::ALL as $key) {
            $this->report($this->auditor, $key)->assertOk()->assertJsonStructure(['data' => ['report', 'columns', 'rows', 'totals', 'meta']]);
            $this->actingAs($this->auditor)->get("/api/v1/reports/{$key}/export?format=xlsx&year={$this->year}")->assertOk();
            $pdf = $this->actingAs($this->auditor)->get("/api/v1/reports/{$key}/export?format=pdf&year={$this->year}");
            $pdf->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent(), $key);
        }

        $this->report($this->auditor, 'overdue')
            ->assertJsonPath('data.meta.total', 1)
            ->assertJsonPath('data.rows.0.number', $assignment->number)
            ->assertJsonPath('data.rows.0.delay_days', 5)
            ->assertJsonPath('data.rows.0.state.label', 'Kechikmoqda');
        $this->report($this->auditor, 'ssc-procurement')
            ->assertJsonPath('data.rows.0.number', $assignment->number)
            ->assertJsonPath('data.rows.0.status.label', 'Yangi')
            ->assertJsonPath('data.rows.0.delay_days', 5);
        $this->report($this->auditor, 'ssc-procurement', ['assignment_status' => 'completed'])->assertJsonPath('data.meta.total', 0);

        // Ombor aylanmasi: joriy yil — kirim 10, chiqim 3; keyingi yil — boshlang‘ich 7
        $this->report($this->auditor, 'stock')
            ->assertJsonPath('data.rows.0.opening', '0.000')
            ->assertJsonPath('data.rows.0.incoming', '10.000')
            ->assertJsonPath('data.rows.0.outgoing', '3.000')
            ->assertJsonPath('data.rows.0.closing', '7.000')
            ->assertJsonPath('data.totals.value', '8400.00');
        $this->report($this->auditor, 'stock', ['year' => $this->year + 1])
            ->assertJsonPath('data.rows.0.opening', '7.000')
            ->assertJsonPath('data.rows.0.incoming', '0.000')
            ->assertJsonPath('data.rows.0.closing', '7.000');
        DB::table('stock_movements')->update(['created_at' => CarbonImmutable::create($this->year - 1, 6, 1, 12)]);
        $this->report($this->auditor, 'stock')->assertJsonPath('data.rows.0.opening', '7.000')->assertJsonPath('data.rows.0.incoming', '0.000');

        // SSC mutaxassisi: faqat o‘z SSC omboridagi qoldiqlar
        $foreign = Warehouse::factory()->create(['organization_id' => Organization::factory()->create()->id]);
        app(StockService::class)->receipt($foreign, $this->laptop, '50', '10.00', $this->auditor);
        $this->report($this->sscUser, 'stock')->assertJsonPath('data.meta.total', 1);
        $this->report($this->auditor, 'stock')->assertJsonPath('data.meta.total', 2);
    }

    public function test_audit_log_is_read_only_and_permission_bound(): void
    {
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);
        $this->act($this->staff, $request, 'submit')->assertOk();

        $this->actingAs($this->head)->getJson('/api/v1/activity-logs')->assertForbidden();
        $this->actingAs($this->auditor)->getJson('/api/v1/activity-logs?filter[action]=purchase_request')
            ->assertOk()
            ->assertJsonPath('data.0.action', fn ($a) => str_starts_with($a, 'purchase_request.'))
            ->assertJsonPath('data.0.causer.name', $this->staff->name)
            ->assertJsonPath('data.0.ip_address', fn ($ip) => $ip !== null);
        $this->actingAs($this->auditor)->getJson("/api/v1/activity-logs?filter[subject_type]=purchase_request&filter[subject_id]={$request->id}")
            ->assertOk()->assertJsonPath('meta.total', fn ($t) => $t >= 2);
        // O‘zbekcha amal nomi bo‘yicha qidiruv (apostrof turidan qat’i nazar)
        $this->actingAs($this->auditor)->getJson('/api/v1/activity-logs?search='.urlencode("bo'lim boshlig'iga"))
            ->assertOk()->assertJsonPath('data.0.action', 'purchase_request.submit');
        $this->actingAs($this->auditor)->getJson('/api/v1/activity-logs?search=%25')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->auditor)->getJson('/api/v1/activity-logs?filter[subject_type]=evil')
            ->assertOk()->assertJsonCount(0, 'data');
        $groups = collect($this->actingAs($this->auditor)->getJson('/api/v1/activity-logs/actions')->assertOk()->json('data'))->pluck('group');
        $this->assertContains('report', $groups);

        // Yozish/o‘chirish marshrutlari yo‘q
        $id = ActivityLog::query()->value('id');
        $this->assertContains($this->actingAs($this->auditor)->deleteJson("/api/v1/activity-logs/{$id}")->status(), [404, 405]);
    }

    private function report(User $user, string $key, array $query = [])
    {
        return $this->actingAs($user)->getJson("/api/v1/reports/{$key}?".http_build_query($query + ['year' => $this->year]));
    }
}
