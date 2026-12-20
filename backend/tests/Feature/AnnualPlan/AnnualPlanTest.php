<?php

namespace Tests\Feature\AnnualPlan;

use App\Models\AnnualPlan;
use App\Models\CatalogItem;
use App\Models\Department;
use App\Models\Organization;
use App\Models\Unit;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class AnnualPlanTest extends TestCase
{
    private Organization $org;

    private Department $dept;

    private Department $otherDept;

    private User $staff;

    private User $head;

    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = $this->organization();
        $this->dept = $this->department($this->org, ['name' => 'IT bo‘limi']);
        $this->otherDept = $this->department($this->org, ['name' => 'Xo‘jalik bo‘limi']);
        $this->staff = $this->userWithRole('department_staff', ['organization_id' => $this->org->id, 'department_id' => $this->dept->id]);
        $this->head = $this->userWithRole('department_head', ['organization_id' => $this->org->id, 'department_id' => $this->dept->id]);
        $this->unit = Unit::factory()->create();
    }

    private function createPlan(?User $user = null): array
    {
        return $this->actingAs($user ?? $this->staff)->postJson('/api/v1/annual-plans', ['year' => 2027])->assertCreated()->json('data');
    }

    private function addItem(int $planId, array $data = [], ?User $user = null)
    {
        return $this->actingAs($user ?? $this->staff)->postJson("/api/v1/annual-plans/{$planId}/items", $data + [
            'name' => 'Printer kartriji', 'type' => 'goods', 'unit_id' => $this->unit->id, 'quantity' => 3, 'unit_price' => '1500000.50', 'expected_month' => 3,
        ]);
    }

    public function test_staff_creates_plan_and_totals_are_calculated_exactly(): void
    {
        $plan = $this->createPlan();
        $this->assertSame('draft', $plan['status']);
        $this->assertSame($this->dept->id, $plan['department_id']);
        $this->assertContains('submit', array_column($plan['available_actions'], 'action'));

        $this->addItem($plan['id'])->assertCreated()->assertJsonPath('data.total_amount', '4500001.50')->assertJsonPath('data.line_no', 1);
        $this->addItem($plan['id'], ['name' => 'Qog‘oz A4', 'quantity' => '0.333', 'unit_price' => '10.01'])->assertCreated()->assertJsonPath('data.total_amount', '3.33');

        $this->actingAs($this->staff)->getJson("/api/v1/annual-plans/{$plan['id']}")->assertOk()
            ->assertJsonPath('data.total_amount', '4500004.83')->assertJsonPath('data.items_count', 2);
    }

    public function test_catalog_item_fields_are_taken_from_catalog(): void
    {
        $catalog = CatalogItem::factory()->create(['name' => 'Noutbuk 15.6', 'specifications' => [['name' => 'RAM', 'value' => '16GB']]]);
        $plan = $this->createPlan();

        $this->addItem($plan['id'], ['catalog_item_id' => $catalog->id, 'name' => null, 'unit_id' => null, 'type' => null, 'quantity' => 2, 'unit_price' => 9000000])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Noutbuk 15.6')
            ->assertJsonPath('data.unit_id', $catalog->unit_id)
            ->assertJsonPath('data.specifications', 'RAM: 16GB')
            ->assertJsonPath('data.total_amount', '18000000.00');
    }

    public function test_item_validation(): void
    {
        $plan = $this->createPlan();
        $this->addItem($plan['id'], ['quantity' => 0, 'unit_price' => -1, 'expected_month' => 13, 'name' => '', 'unit_id' => null])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity', 'unit_price', 'expected_month', 'name', 'unit_id']);
        $this->addItem($plan['id'], ['quantity' => '1.2345', 'unit_price' => '10.555'])->assertJsonValidationErrors(['quantity', 'unit_price']);
    }

    public function test_one_plan_per_department_and_year(): void
    {
        $this->createPlan();
        $this->actingAs($this->head)->postJson('/api/v1/annual-plans', ['year' => 2027])->assertUnprocessable()->assertJsonValidationErrors('year');
        $this->actingAs($this->head)->postJson('/api/v1/annual-plans', ['year' => 2028])->assertCreated();
    }

    public function test_staff_cannot_create_plan_for_another_department(): void
    {
        $this->actingAs($this->staff)->postJson('/api/v1/annual-plans', ['year' => 2027, 'department_id' => $this->otherDept->id])
            ->assertUnprocessable()->assertJsonValidationErrors('department_id');
    }

    public function test_other_department_cannot_access_plan(): void
    {
        $plan = $this->createPlan();
        $this->addItem($plan['id'])->assertCreated();
        $outsider = $this->userWithRole('department_head', ['organization_id' => $this->org->id, 'department_id' => $this->otherDept->id]);

        $this->actingAs($outsider)->getJson("/api/v1/annual-plans/{$plan['id']}")->assertForbidden();
        $this->actingAs($outsider)->getJson("/api/v1/annual-plans/{$plan['id']}/items")->assertForbidden();
        $this->addItem($plan['id'], [], $outsider)->assertForbidden();
        $this->actingAs($outsider)->postJson("/api/v1/annual-plans/{$plan['id']}/transitions/submit")->assertForbidden();
        $this->assertNotContains($plan['id'], collect($this->actingAs($outsider)->getJson('/api/v1/annual-plans')->json('data'))->pluck('id'));

        // Xaridlar bo‘limi (scope.organization) ko‘radi, lekin tahrirlay olmaydi
        $officer = $this->userWithRole('procurement_officer', ['organization_id' => $this->org->id]);
        $this->actingAs($officer)->getJson("/api/v1/annual-plans/{$plan['id']}")->assertOk()->assertJsonPath('data.can.update', false);
        $this->addItem($plan['id'], [], $officer)->assertForbidden();
    }

    public function test_full_workflow_creates_version_and_locks_editing(): void
    {
        $plan = $this->createPlan();
        $itemId = $this->addItem($plan['id'])->json('data.id');
        $id = $plan['id'];

        $this->actingAs($this->staff)->postJson("/api/v1/annual-plans/{$id}/transitions/submit", ['expected_status' => 'draft'])
            ->assertOk()->assertJsonPath('data.status', 'submitted');

        // Yuborilgandan keyin tahrirlash taqiqlanadi
        $this->addItem($id)->assertForbidden();
        $this->actingAs($this->staff)->putJson("/api/v1/annual-plans/{$id}/items/{$itemId}", ['name' => 'X', 'unit_id' => $this->unit->id, 'type' => 'goods', 'quantity' => 1, 'unit_price' => 1])->assertForbidden();
        // Xodim tasdiqlay olmaydi
        $this->actingAs($this->staff)->postJson("/api/v1/annual-plans/{$id}/transitions/approve")->assertForbidden();

        $this->actingAs($this->head)->getJson("/api/v1/annual-plans/{$id}")->assertJsonPath('data.available_actions.0.action', 'approve');
        $this->actingAs($this->head)->postJson("/api/v1/annual-plans/{$id}/transitions/approve", ['expected_status' => 'submitted'])
            ->assertOk()->assertJsonPath('data.status', 'approved')->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.approved_total_amount', '4500001.50');

        $items = $this->actingAs($this->staff)->getJson("/api/v1/annual-plans/{$id}/items")->assertOk()->json('data');
        $this->assertSame('3.000', $items[0]['approved_quantity']);
        $this->assertSame('3.000', $items[0]['remaining_quantity']);
        $this->assertSame('approved', $items[0]['status']);

        $versions = $this->actingAs($this->staff)->getJson("/api/v1/annual-plans/{$id}/versions")->assertOk()->json('data');
        $this->assertCount(1, $versions);
        $snapshot = $this->actingAs($this->staff)->getJson("/api/v1/annual-plans/{$id}/versions/1")->assertOk()->json('data.snapshot');
        $this->assertSame('Printer kartriji', $snapshot['items'][0]['name']);

        $this->assertDatabaseHas('approvals', ['approvable_type' => 'annual_plan', 'approvable_id' => $id, 'stage' => 'department_head', 'decision' => 'approved', 'user_id' => $this->head->id]);
        $this->assertDatabaseHas('activity_logs', ['subject_type' => 'annual_plan', 'subject_id' => $id, 'action' => 'annual_plan.approve', 'old_status' => 'submitted', 'new_status' => 'approved']);
    }

    public function test_double_approval_conflict_invalid_sequence_and_required_comment(): void
    {
        $plan = $this->createPlan();
        $this->addItem($plan['id']);
        $id = $plan['id'];

        // Noto‘g‘ri ketma-ketlik: qoralamani tasdiqlash
        $this->actingAs($this->head)->postJson("/api/v1/annual-plans/{$id}/transitions/approve")->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');

        $this->actingAs($this->staff)->postJson("/api/v1/annual-plans/{$id}/transitions/submit")->assertOk();
        // Qaytarishda izoh majburiy
        $this->actingAs($this->head)->postJson("/api/v1/annual-plans/{$id}/transitions/return", ['comment' => '  '])->assertUnprocessable()->assertJsonValidationErrors('comment');

        $this->actingAs($this->head)->postJson("/api/v1/annual-plans/{$id}/transitions/approve", ['expected_status' => 'submitted'])->assertOk();
        // Ikkinchi (eskirgan sahifadan) tasdiqlash — 409
        $this->actingAs($this->head)->postJson("/api/v1/annual-plans/{$id}/transitions/approve", ['expected_status' => 'submitted'])
            ->assertStatus(409)->assertJsonPath('code', 'conflict');
        $this->assertSame(1, AnnualPlan::find($id)->versions()->count());
    }

    public function test_return_resubmit_reopen_and_second_version(): void
    {
        $plan = $this->createPlan();
        $itemId = $this->addItem($plan['id'])->json('data.id');
        $id = $plan['id'];
        $base = "/api/v1/annual-plans/{$id}/transitions";

        $this->actingAs($this->staff)->postJson("{$base}/submit")->assertOk();
        $this->actingAs($this->head)->postJson("{$base}/return", ['comment' => 'Narxlarni aniqlashtiring'])->assertOk()->assertJsonPath('data.status', 'returned');
        $this->assertDatabaseHas('approvals', ['approvable_id' => $id, 'decision' => 'returned', 'comment' => 'Narxlarni aniqlashtiring']);

        // Qaytarilgan talabnoma tahrirlanadi va qayta yuboriladi
        $this->actingAs($this->staff)->putJson("/api/v1/annual-plans/{$id}/items/{$itemId}", ['name' => 'Printer kartriji', 'type' => 'goods', 'unit_id' => $this->unit->id, 'quantity' => 4, 'unit_price' => 1000])->assertOk();
        $this->actingAs($this->staff)->postJson("{$base}/submit")->assertOk();
        $this->actingAs($this->head)->postJson("{$base}/approve")->assertOk()->assertJsonPath('data.version', 1);

        // Qayta ochish (izoh majburiy) — eski tasdiqlangan limit amal qiladi
        $this->actingAs($this->head)->postJson("{$base}/reopen")->assertUnprocessable();
        $this->actingAs($this->head)->postJson("{$base}/reopen", ['comment' => 'Qo‘shimcha ehtiyoj'])->assertOk()->assertJsonPath('data.status', 'revision');
        $this->actingAs($this->staff)->putJson("/api/v1/annual-plans/{$id}/items/{$itemId}", ['name' => 'Printer kartriji', 'type' => 'goods', 'unit_id' => $this->unit->id, 'quantity' => 6, 'unit_price' => 1000])
            ->assertOk()->assertJsonPath('data.status', 'modified')->assertJsonPath('data.approved_quantity', '4.000');

        $this->actingAs($this->staff)->postJson("{$base}/submit")->assertOk();
        $this->actingAs($this->head)->postJson("{$base}/approve")->assertOk()->assertJsonPath('data.version', 2)->assertJsonPath('data.approved_total_amount', '6000.00');
        $this->assertSame(2, AnnualPlan::find($id)->versions()->count());
    }

    public function test_head_of_another_department_cannot_approve(): void
    {
        $plan = $this->createPlan();
        $this->addItem($plan['id']);
        $this->actingAs($this->staff)->postJson("/api/v1/annual-plans/{$plan['id']}/transitions/submit")->assertOk();
        $otherHead = $this->userWithRole('department_head', ['organization_id' => $this->org->id, 'department_id' => $this->otherDept->id]);

        $this->actingAs($otherHead)->postJson("/api/v1/annual-plans/{$plan['id']}/transitions/approve")->assertForbidden();
    }

    public function test_empty_plan_cannot_be_submitted_and_only_draft_can_be_deleted(): void
    {
        $plan = $this->createPlan();
        $this->actingAs($this->staff)->postJson("/api/v1/annual-plans/{$plan['id']}/transitions/submit")->assertUnprocessable()->assertJsonPath('code', 'empty_plan');

        $this->addItem($plan['id']);
        $this->actingAs($this->staff)->postJson("/api/v1/annual-plans/{$plan['id']}/transitions/submit")->assertOk();
        $this->actingAs($this->staff)->deleteJson("/api/v1/annual-plans/{$plan['id']}")->assertForbidden();

        $draft = $this->actingAs($this->head)->postJson('/api/v1/annual-plans', ['year' => 2029])->json('data');
        $this->actingAs($this->head)->deleteJson("/api/v1/annual-plans/{$draft['id']}")->assertOk();
        $this->assertDatabaseMissing('annual_plans', ['id' => $draft['id']]);
    }

    public function test_item_deletion_renumbers_lines(): void
    {
        $plan = $this->createPlan();
        $first = $this->addItem($plan['id'])->json('data.id');
        $this->addItem($plan['id'], ['name' => 'Ikkinchi']);
        $this->addItem($plan['id'], ['name' => 'Uchinchi']);

        $this->actingAs($this->staff)->deleteJson("/api/v1/annual-plans/{$plan['id']}/items/{$first}")->assertOk();
        $items = $this->actingAs($this->staff)->getJson("/api/v1/annual-plans/{$plan['id']}/items")->json('data');
        $this->assertSame([1, 2], array_column($items, 'line_no'));
        $this->assertSame('Ikkinchi', $items[0]['name']);
    }

    public function test_item_of_another_plan_cannot_be_modified_through_url(): void
    {
        $plan = $this->createPlan();
        $foreignPlan = AnnualPlan::factory()->create(['department_id' => $this->otherDept->id]);
        $foreignItem = $foreignPlan->items()->create(['line_no' => 1, 'name' => 'X', 'type' => 'goods', 'unit_id' => $this->unit->id, 'quantity' => 1, 'unit_price' => 1, 'total_amount' => 1]);

        $this->actingAs($this->staff)->deleteJson("/api/v1/annual-plans/{$plan['id']}/items/{$foreignItem->id}")->assertNotFound();
    }

    public function test_export_returns_xlsx_with_items(): void
    {
        $plan = $this->createPlan();
        $this->addItem($plan['id']);

        $response = $this->actingAs($this->staff)->get("/api/v1/annual-plans/{$plan['id']}/export")->assertOk();
        $this->assertStringContainsString('spreadsheetml', $response->headers->get('Content-Type'));

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $response->streamedContent());
        $values = collect(IOFactory::load($path)->getActiveSheet()->toArray())->flatten()->filter()->all();
        unlink($path);
        $this->assertContains('Printer kartriji', $values);
    }
}
