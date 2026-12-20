<?php

namespace Tests\Feature\Reports;

use App\Models\AnnualPlanItem;
use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Organization;
use App\Models\ProcurementAssignment;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PurchasingFixtures;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use PurchasingFixtures;

    private int $year;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPurchasing();
        Storage::fake('local');
        $this->year = (int) CarbonImmutable::now(config('app.display_timezone'))->year;
    }

    public function test_dashboard_counts_requests_awaiting_edo_letter(): void
    {
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);
        $this->act($this->staff, $request, 'submit')->assertOk();
        $this->act($this->head, $request, 'approve')->assertOk();
        $this->act($this->procurement, $request, 'approve')->assertOk();

        $this->dashboard($this->management)->assertOk()
            ->assertJsonPath('data.kpi.requests_awaiting_edo_letter', 1)
            ->assertJsonPath('data.kpi.requests_in_approval', 0)
            ->assertJsonMissingPath('data.kpi.requests_awaiting_management');
    }

    public function test_statistics_respect_department_and_organization_scope(): void
    {
        // IT bo‘limi: talabnoma 10 000, so‘rov 2 000 (kelishuvda). Xo‘jalik bo‘limi: talabnoma 1 000, so‘rov 600.
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $otherPlan = $this->approvedPlan([['5', '200.00']], $this->otherDept);
        $otherPlan->update(['year' => $this->year]);
        $this->assertSame($this->year, $plan->year);

        $request = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);
        $this->act($this->staff, $request, 'submit')->assertOk();
        $other = $this->makeRequest($otherPlan, [[$this->planItem($otherPlan), '3']], $this->otherHead);
        $this->act($this->otherHead, $other, 'submit')->assertOk();
        $this->makeRequest($plan, [[$this->planItem($plan), '1']]); // qoralama — statistikaga kirmaydi

        // Bo‘lim boshlig‘i — faqat o‘z bo‘limi
        $head = $this->dashboard($this->head)->assertOk();
        $head->assertJsonPath('data.kpi.plans_count', 1)
            ->assertJsonPath('data.kpi.plans_amount', '10000.00')
            ->assertJsonPath('data.kpi.requests_total', 1)
            ->assertJsonPath('data.kpi.requests_amount', '2000.00')
            ->assertJsonPath('data.kpi.requests_in_approval', 1)
            ->assertJsonPath('data.sections.stock', false)
            ->assertJsonMissingPath('data.kpi.stock_value')
            ->assertJsonPath('data.charts.amount_by_organization.0.plan_amount', '10000.00')
            ->assertJsonPath('data.charts.amount_by_organization.0.request_amount', '2000.00');
        $month = (int) CarbonImmutable::now(config('app.display_timezone'))->month;
        $this->assertSame(1, $head->json('data.charts.requests_by_month.'.($month - 1).'.count'));
        $this->assertSame([['status' => 'submitted_to_head', 'count' => 1]], array_map(
            fn ($r) => ['status' => $r['status'], 'count' => $r['count']], $head->json('data.charts.requests_by_status')));

        // Rahbariyat — butun tashkilot
        $this->dashboard($this->management)->assertOk()
            ->assertJsonPath('data.kpi.plans_count', 2)
            ->assertJsonPath('data.kpi.plans_amount', '11000.00')
            ->assertJsonPath('data.kpi.requests_total', 2)
            ->assertJsonPath('data.kpi.requests_amount', '2600.00')
            ->assertJsonPath('data.sections.stock', true);

        // Rahbariyat bo‘lim filtri bilan
        $this->dashboard($this->management, ['department_id' => $this->otherDept->id])
            ->assertJsonPath('data.kpi.plans_amount', '1000.00')
            ->assertJsonPath('data.kpi.requests_amount', '600.00');

        // Bo‘lim boshlig‘i boshqa bo‘lim filtrini qo‘ysa ham begona ma’lumot ko‘rinmaydi
        $this->dashboard($this->head, ['department_id' => $this->otherDept->id])
            ->assertJsonPath('data.kpi.plans_count', 0)
            ->assertJsonPath('data.kpi.requests_total', 0)
            ->assertJsonPath('data.kpi.requests_amount', '0.00');

        // Status filtri
        $this->dashboard($this->management, ['status' => 'management_review'])->assertJsonPath('data.kpi.requests_total', 0);
        $this->dashboard($this->management, ['status' => 'submitted_to_head,returned'])->assertJsonPath('data.kpi.requests_total', 2);
        $this->dashboard($this->management, ['status' => 'unknown'])->assertUnprocessable();

        // Boshqa yil
        $this->dashboard($this->management, ['year' => $this->year - 1])
            ->assertJsonPath('data.kpi.plans_count', 0)->assertJsonPath('data.kpi.requests_total', 0);
    }

    public function test_category_filter_limits_amounts_to_matching_lines(): void
    {
        $furniture = Category::factory()->create(['name' => 'Mebel']);
        $chairCategory = Category::factory()->create(['name' => 'Stullar', 'parent_id' => $furniture->id]);
        $chair = CatalogItem::factory()->create(['unit_id' => $this->unit->id, 'name' => 'Stul', 'category_id' => $chairCategory->id]);
        $plan = $this->approvedPlan([['10', '1000.00'], ['20', '50.00', $chair]]);
        AnnualPlanItem::query()->where('annual_plan_id', $plan->id)->where('line_no', 2)->update(['category_id' => $chairCategory->id]);

        $request = $this->makeRequest($plan, [[$this->planItem($plan, 1), '1'], [$this->planItem($plan, 2), '4']]);
        $this->act($this->staff, $request, 'submit')->assertOk();

        // Ota kategoriya bo‘yicha filtr subkategoriyani ham qamraydi
        $this->dashboard($this->management, ['category_id' => $furniture->id])->assertOk()
            ->assertJsonPath('data.kpi.plans_count', 1)
            ->assertJsonPath('data.kpi.plans_amount', '1000.00')
            ->assertJsonPath('data.kpi.requests_total', 1)
            ->assertJsonPath('data.kpi.requests_amount', '200.00');
        $this->dashboard($this->management)
            ->assertJsonPath('data.kpi.plans_amount', '11000.00')
            ->assertJsonPath('data.kpi.requests_amount', '1200.00');
    }

    public function test_procurement_deadlines_and_stock_kpis(): void
    {
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);
        $this->advanceToSsc($request);
        $assignment = ProcurementAssignment::query()->where('purchase_request_id', $request->id)->firstOrFail();

        $this->dashboard($this->sscUser)->assertOk()
            ->assertJsonPath('data.kpi.assignments_sent', 1)
            ->assertJsonPath('data.kpi.assignments_new', 1)
            ->assertJsonPath('data.kpi.assignments_overdue', 0)
            ->assertJsonPath('data.sections.plans', false)
            ->assertJsonMissingPath('data.kpi.plans_count');

        $today = CarbonImmutable::now(config('app.display_timezone'));
        $assignment->update(['due_date' => $today->subDays(3)->toDateString()]);
        $response = $this->dashboard($this->sscUser)
            ->assertJsonPath('data.kpi.assignments_overdue', 1)
            ->assertJsonPath('data.charts.deadlines.overdue.0.number', $assignment->number)
            ->assertJsonPath('data.charts.deadlines.overdue.0.delay_days', 3);
        $buckets = collect($response->json('data.charts.deadlines.buckets'))->pluck('count', 'key');
        $this->assertSame(1, $buckets['overdue']);
        $this->assertSame(0, $buckets['on_time']);

        $assignment->update(['due_date' => $today->addDay()->toDateString()]);
        $buckets = collect($this->dashboard($this->sscUser)->json('data.charts.deadlines.buckets'))->pluck('count', 'key');
        $this->assertSame(1, $buckets['due_soon']);
        $this->assertSame(0, $buckets['overdue']);

        // Bo‘lim boshlig‘ining o‘z so‘roviga tegishli topshiriq ko‘rinadi, boshqa bo‘limniki — yo‘q
        $this->dashboard($this->head)->assertJsonPath('data.kpi.assignments_sent', 1);
        $this->dashboard($this->otherHead)->assertJsonPath('data.kpi.assignments_sent', 0);

        // Ombor: faqat ko‘rish doirasidagi omborlar
        $warehouse = Warehouse::factory()->create(['organization_id' => $this->ssc->id]);
        $foreign = Warehouse::factory()->create(['organization_id' => Organization::factory()->create()->id]);
        StockBalance::query()->create(['warehouse_id' => $warehouse->id, 'catalog_item_id' => $this->laptop->id, 'quantity' => '3', 'reserved_quantity' => '0', 'last_unit_price' => '1500.50']);
        StockBalance::query()->create(['warehouse_id' => $foreign->id, 'catalog_item_id' => $this->laptop->id, 'quantity' => '100', 'reserved_quantity' => '0', 'last_unit_price' => '10.00']);
        $this->dashboard($this->sscUser)
            ->assertJsonPath('data.kpi.stock_positions', 1)
            ->assertJsonPath('data.kpi.stock_value', '4501.50');
    }

    public function test_dashboard_requires_permission(): void
    {
        $this->getJson('/api/v1/dashboard')->assertUnauthorized();
        $nobody = User::factory()->create(['organization_id' => $this->org->id]);
        $this->actingAs($nobody)->getJson('/api/v1/dashboard')->assertForbidden();
    }

    private function dashboard(User $user, array $query = [])
    {
        return $this->actingAs($user)->getJson('/api/v1/dashboard?'.http_build_query($query + ['year' => $this->year]));
    }
}
