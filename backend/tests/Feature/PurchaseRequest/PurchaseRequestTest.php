<?php

namespace Tests\Feature\PurchaseRequest;

use Tests\Concerns\PurchasingFixtures;
use Tests\TestCase;

class PurchaseRequestTest extends TestCase
{
    use PurchasingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPurchasing();
    }

    public function test_staff_creates_request_from_approved_plan(): void
    {
        $plan = $this->approvedPlan([['10', '1500000.00'], ['20', '45000.00']]);

        $response = $this->actingAs($this->staff)->postJson('/api/v1/purchase-requests', [
            'annual_plan_id' => $plan->id,
            'title' => 'Noutbuklar xaridi',
            'justification' => 'Yangi xodimlar',
            'needed_by' => now('Asia/Tashkent')->addDays(20)->toDateString(),
            'items' => [
                ['annual_plan_item_id' => $this->planItem($plan, 1)->id, 'quantity' => '3'],
                ['annual_plan_item_id' => $this->planItem($plan, 2)->id, 'quantity' => '2.5', 'unit_price' => '44000.50', 'specifications' => 'A4, 80 g/m²'],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.department_id', $this->dept->id)
            ->assertJsonPath('data.total_amount', '4610001.25')
            ->assertJsonPath('data.purchase_amount', '4610001.25')
            ->assertJsonPath('data.items.0.unit_price', '1500000.00')
            ->assertJsonPath('data.items.1.specifications', 'A4, 80 g/m²')
            ->assertJsonPath('data.exceeds_limit', false)
            ->assertJsonPath('data.can.update', true);
        $this->assertMatchesRegularExpression('/^PR-\d{4}-\d{6}$/', $response->json('data.number'));
        $this->assertSame(['submit', 'cancel'], array_column($response->json('data.available_actions'), 'action'));
    }

    public function test_request_requires_approved_plan_and_its_own_items(): void
    {
        $draftPlan = $this->approvedPlan();
        $draftPlan->update(['version' => 0, 'status' => 'draft']);
        $plan = $this->approvedPlan();
        $foreignPlan = $this->approvedPlan();

        $this->actingAs($this->staff)->postJson('/api/v1/purchase-requests', [
            'annual_plan_id' => $draftPlan->id, 'title' => 'X', 'justification' => 'Y',
            'items' => [['annual_plan_item_id' => $this->planItem($draftPlan)->id, 'quantity' => '1']],
        ])->assertUnprocessable()->assertJsonValidationErrors('annual_plan_id');

        $this->actingAs($this->staff)->postJson('/api/v1/purchase-requests', [
            'annual_plan_id' => $plan->id, 'title' => 'X', 'justification' => 'Y',
            'items' => [['annual_plan_item_id' => $this->planItem($foreignPlan)->id, 'quantity' => '1']],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.annual_plan_item_id');

        $this->actingAs($this->staff)->postJson('/api/v1/purchase-requests', [
            'annual_plan_id' => $plan->id, 'title' => 'X', 'justification' => 'Y', 'items' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors('items');
    }

    public function test_other_department_cannot_see_or_edit_request(): void
    {
        $plan = $this->approvedPlan();
        $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '2']], $this->head);

        $this->actingAs($this->otherHead)->getJson("/api/v1/purchase-requests/{$request->id}")->assertForbidden();
        $this->actingAs($this->otherHead)->putJson("/api/v1/purchase-requests/{$request->id}", ['title' => 'Hack'])->assertForbidden();
        $this->actingAs($this->otherHead)->getJson('/api/v1/purchase-requests')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->head)->getJson('/api/v1/purchase-requests')->assertOk()->assertJsonCount(2, 'data');
        // SSC xodimi — topshiriq yo‘q ekan, ko‘rmaydi
        $this->actingAs($this->sscUser)->getJson("/api/v1/purchase-requests/{$request->id}")->assertForbidden();
    }

    public function test_update_syncs_items_and_is_blocked_after_submit(): void
    {
        $plan = $this->approvedPlan([['10', '100.00'], ['5', '200.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan, 1), '2']]);
        $itemId = $request->items()->first()->id;

        $this->actingAs($this->staff)->putJson("/api/v1/purchase-requests/{$request->id}", [
            'title' => 'Yangilangan',
            'items' => [
                ['id' => $itemId, 'annual_plan_item_id' => $this->planItem($plan, 1)->id, 'quantity' => '4'],
                ['annual_plan_item_id' => $this->planItem($plan, 2)->id, 'quantity' => '1'],
            ],
        ])->assertOk()
            ->assertJsonPath('data.title', 'Yangilangan')
            ->assertJsonCount(2, 'data.items')
            ->assertJsonPath('data.items.0.id', $itemId)
            ->assertJsonPath('data.total_amount', '600.00');

        $this->act($this->staff, $request, 'submit')->assertOk()->assertJsonPath('data.status', 'submitted_to_head');
        $this->actingAs($this->staff)->putJson("/api/v1/purchase-requests/{$request->id}", ['title' => 'Kech'])->assertForbidden();
        $this->actingAs($this->staff)->deleteJson("/api/v1/purchase-requests/{$request->id}")->assertForbidden();
    }

    public function test_limit_exceeded_blocks_submit_with_details(): void
    {
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '12']]);
        $this->assertTrue($request->fresh()->exceeds_limit);

        $this->act($this->staff, $request, 'submit')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'limit_exceeded')
            ->assertJsonPath('details.items.0.remaining_quantity', '10.000')
            ->assertJsonPath('details.items.0.requested_quantity', '12.000');
        $this->assertSame('draft', $request->fresh()->status->value);

        // Narx oshgani uchun summa limiti ham tekshiriladi
        $priceRequest = $this->makeRequest($plan, [[$this->planItem($plan), '10', '1000.01']]);
        $this->act($this->staff, $priceRequest, 'submit')->assertUnprocessable()->assertJsonPath('code', 'limit_exceeded')
            ->assertJsonPath('details.items.0.amount_exceeded', true);
    }

    public function test_limit_counts_other_submitted_requests_but_not_drafts(): void
    {
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $first = $this->makeRequest($plan, [[$this->planItem($plan), '6']]);
        $draft = $this->makeRequest($plan, [[$this->planItem($plan), '9']]); // qoralama limitni egallamaydi
        $this->act($this->staff, $first, 'submit')->assertOk();

        $second = $this->makeRequest($plan, [[$this->planItem($plan), '5']]);
        $this->act($this->staff, $second, 'submit')->assertUnprocessable()->assertJsonPath('details.items.0.used_quantity', '6.000');

        $this->actingAs($this->staff)->putJson("/api/v1/purchase-requests/{$second->id}", [
            'items' => [['id' => $second->items()->first()->id, 'annual_plan_item_id' => $this->planItem($plan)->id, 'quantity' => '4']],
        ])->assertOk();
        $this->act($this->staff, $second, 'submit')->assertOk();

        // Birinchisi rad etilsa limit qaytadi
        $this->act($this->head, $first, 'reject', ['comment' => 'Kerak emas'])->assertOk();
        $this->actingAs($this->staff)->getJson("/api/v1/purchase-requests/{$draft->id}")
            ->assertJsonPath('data.limits.items.0.used_quantity', '4.000')
            ->assertJsonPath('data.limits.items.0.remaining_quantity', '6.000');
    }

    public function test_limit_override_requires_permission_and_reason(): void
    {
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '11']]);
        $this->staff->givePermissionTo('purchase_requests.exceed_limit');

        $this->act($this->staff, $request, 'submit')->assertUnprocessable()->assertJsonValidationErrors('limit_override_reason');
        $this->act($this->staff, $request, 'submit', ['limit_override_reason' => 'Shoshilinch ehtiyoj, talabnoma keyin yangilanadi'])
            ->assertOk()
            ->assertJsonPath('data.status', 'submitted_to_head')
            ->assertJsonPath('data.exceeds_limit', true)
            ->assertJsonPath('data.limit_override_reason', 'Shoshilinch ehtiyoj, talabnoma keyin yangilanadi')
            ->assertJsonPath('data.items.0.exceeds_limit', true);
    }

    public function test_check_limits_preview_endpoint(): void
    {
        $plan = $this->approvedPlan([['10', '1000.00'], ['4', '50.00']]);
        $submitted = $this->makeRequest($plan, [[$this->planItem($plan, 1), '7']]);
        $this->act($this->staff, $submitted, 'submit')->assertOk();

        $this->actingAs($this->staff)->postJson('/api/v1/purchase-requests/check-limits', [
            'annual_plan_id' => $plan->id,
            'items' => [
                ['annual_plan_item_id' => $this->planItem($plan, 1)->id, 'quantity' => '4'],
                ['annual_plan_item_id' => $this->planItem($plan, 2)->id, 'quantity' => '4', 'unit_price' => '50'],
            ],
        ])->assertOk()
            ->assertJsonPath('data.exceeds', true)
            ->assertJsonPath('data.items.0.remaining_quantity', '3.000')
            ->assertJsonPath('data.items.0.exceeds', true)
            ->assertJsonPath('data.items.1.exceeds', false);

        $this->actingAs($this->otherHead)->postJson('/api/v1/purchase-requests/check-limits', [
            'annual_plan_id' => $plan->id, 'items' => [['annual_plan_item_id' => $this->planItem($plan, 1)->id, 'quantity' => '1']],
        ])->assertForbidden();
    }

    public function test_owner_can_cancel_and_delete_draft(): void
    {
        $plan = $this->approvedPlan();
        $toDelete = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        $toCancel = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);

        $this->actingAs($this->staff)->deleteJson("/api/v1/purchase-requests/{$toDelete->id}")->assertOk();
        $this->assertSoftDeleted('purchase_requests', ['id' => $toDelete->id]);

        $this->act($this->staff, $toCancel, 'cancel')->assertOk()->assertJsonPath('data.status', 'cancelled')->assertJsonPath('data.is_final', true);
        $this->assertNotNull($toCancel->fresh()->cancelled_at);
        $this->act($this->staff, $toCancel, 'submit')->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
    }
}
