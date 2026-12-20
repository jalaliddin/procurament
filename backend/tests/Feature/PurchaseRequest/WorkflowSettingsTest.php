<?php

namespace Tests\Feature\PurchaseRequest;

use App\Models\RequestStatus;
use App\Models\WorkflowTransition;
use Tests\Concerns\PurchasingFixtures;
use Tests\TestCase;

class WorkflowSettingsTest extends TestCase
{
    use PurchasingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPurchasing();
    }

    public function test_admin_configures_transitions_but_cannot_break_chain(): void
    {
        $admin = $this->userWithRole('super_admin', ['organization_id' => $this->org->id]);
        $approve = WorkflowTransition::query()->where(['entity' => 'purchase_request', 'from_status' => 'submitted_to_head', 'action' => 'approve'])->firstOrFail();
        $reject = WorkflowTransition::query()->where(['entity' => 'purchase_request', 'from_status' => 'submitted_to_head', 'action' => 'reject'])->firstOrFail();

        $this->actingAs($this->head)->getJson('/api/v1/workflow-transitions')->assertForbidden();
        $this->actingAs($admin)->getJson('/api/v1/workflow-transitions?entity=purchase_request')->assertOk()
            ->assertJsonFragment(['id' => $approve->id, 'can_deactivate' => false]);

        $this->actingAs($admin)->putJson("/api/v1/workflow-transitions/{$approve->id}", ['is_active' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('is_active');
        $this->actingAs($admin)->putJson("/api/v1/workflow-transitions/{$approve->id}", ['label' => 'Kelishish', 'requires_comment' => true])->assertOk();
        $this->actingAs($admin)->putJson("/api/v1/workflow-transitions/{$reject->id}", ['is_active' => false])->assertOk();

        // Endi bo‘lim boshlig‘i rad eta olmaydi, tasdiqlash esa izoh talab qiladi
        $plan = $this->approvedPlan();
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        $this->act($this->staff, $request, 'submit')->assertOk();
        $actions = $this->actingAs($this->head)->getJson("/api/v1/purchase-requests/{$request->id}")->json('data.available_actions');
        $this->assertSame(['approve', 'return'], array_column($actions, 'action'));
        $this->assertSame('Kelishish', $actions[0]['label']);
        $this->act($this->head, $request, 'reject', ['comment' => 'x'])->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
        $this->act($this->head, $request, 'approve')->assertUnprocessable()->assertJsonValidationErrors('comment');
    }

    public function test_admin_renames_status(): void
    {
        $admin = $this->userWithRole('super_admin', ['organization_id' => $this->org->id]);
        $this->actingAs($admin)->putJson('/api/v1/request-statuses/draft', ['name' => 'Loyiha', 'color' => 'purple'])
            ->assertUnprocessable()->assertJsonValidationErrors('color');
        $this->actingAs($admin)->putJson('/api/v1/request-statuses/draft', ['name' => 'Loyiha', 'color' => 'yellow'])->assertOk();
        $this->assertSame('Loyiha', RequestStatus::map()['draft']['name']);

        $plan = $this->approvedPlan();
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        $this->actingAs($this->staff)->getJson("/api/v1/purchase-requests/{$request->id}")
            ->assertJsonPath('data.status_label', 'Loyiha')->assertJsonPath('data.status_color', 'yellow');
    }
}
