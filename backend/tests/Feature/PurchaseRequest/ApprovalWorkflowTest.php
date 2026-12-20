<?php

namespace Tests\Feature\PurchaseRequest;

use App\Models\ActivityLog;
use App\Models\Approval;
use App\Models\Attachment;
use App\Models\Organization;
use App\Models\ProcurementAssignment;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PurchasingFixtures;
use Tests\TestCase;

class ApprovalWorkflowTest extends TestCase
{
    use PurchasingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPurchasing();
        Storage::fake('local');
    }

    public function test_full_chain_creates_ssc_assignment_and_letter_pdf(): void
    {
        $plan = $this->approvedPlan([['10', '1500000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '4']]);

        $this->act($this->staff, $request, 'submit')->assertOk()->assertJsonPath('data.status', 'submitted_to_head');
        $this->act($this->head, $request, 'approve', ['expected_status' => 'submitted_to_head'])->assertOk()->assertJsonPath('data.status', 'procurement_review');
        $this->act($this->procurement, $request, 'approve')->assertOk()->assertJsonPath('data.status', 'procurement_agreed');
        $this->act($this->procurement, $request, 'send_to_management')->assertOk()->assertJsonPath('data.status', 'management_review');

        // Xat yaratilayotgan paytda rahbar tasdig‘i allaqachon yozilgan bo‘lishi kerak (xatdagi kelishuv tarixi to‘liq)
        $managementApprovedBeforeLetter = null;
        ActivityLog::created(function (ActivityLog $log) use (&$managementApprovedBeforeLetter) {
            if ($log->action === 'attachment.generated') {
                $managementApprovedBeforeLetter = Approval::query()->where('stage', 'management')->exists();
            }
        });

        $response = $this->act($this->management, $request, 'approve', ['comment' => 'Roziman']);
        $response->assertOk()
            ->assertJsonPath('data.status', 'sent_to_ssc')
            ->assertJsonPath('data.assignment.status', 'new')
            ->assertJsonPath('data.assignment.ssc_organization.id', $this->ssc->id)
            ->assertJsonCount(3, 'data.approvals')
            ->assertJsonPath('data.approvals.0.stage', 'department_head')
            ->assertJsonPath('data.approvals.1.stage', 'procurement')
            ->assertJsonPath('data.approvals.2.stage', 'management')
            ->assertJsonPath('data.approvals.2.comment', 'Roziman');

        $assignment = ProcurementAssignment::query()->where('purchase_request_id', $request->id)->firstOrFail();
        $this->assertMatchesRegularExpression('/^TX-\d{4}-\d{5}$/', $assignment->number);
        $this->assertSame('6000000.00', (string) $assignment->total_amount);
        $this->assertSame(now('Asia/Tashkent')->addDays(30)->toDateString(), $assignment->due_date->toDateString());

        $letter = Attachment::query()->where('attachable_type', 'procurement_assignment')->where('attachable_id', $assignment->id)->firstOrFail();
        $this->assertSame('assignment_letter', $letter->document_type);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($letter->path));
        $this->assertSame($letter->id, $response->json('data.letter.id'));
        $this->assertTrue($managementApprovedBeforeLetter);

        // Muallif xatni yuklab ola oladi, boshqa bo‘lim — yo‘q
        $this->actingAs($this->staff)->get("/api/v1/attachments/{$letter->id}/download")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->otherHead)->get("/api/v1/attachments/{$letter->id}/download")->assertForbidden();
        // SSC xodimi endi so‘rovni ko‘radi
        $this->actingAs($this->sscUser)->getJson("/api/v1/purchase-requests/{$request->id}")->assertOk();

        // Timeline: rahbar tasdig‘i va avtomatik «SSCga yuborildi» ikkalasi ham bor
        $actions = $this->actingAs($this->staff)->getJson("/api/v1/purchase-requests/{$request->id}/timeline")->assertOk()->json('data.*.action');
        $this->assertContains('purchase_request.approve', $actions);
        $this->assertContains('purchase_request.send_to_ssc', $actions);
        $this->assertContains('procurement_assignment.created', $actions);
        $this->assertContains('attachment.generated', $actions);
    }

    public function test_wrong_sequence_and_missing_permission(): void
    {
        $plan = $this->approvedPlan();
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);

        // Qoralamani tasdiqlab bo‘lmaydi
        $this->act($this->head, $request, 'approve')->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
        $this->act($this->staff, $request, 'submit')->assertOk();
        // Bo‘lim bosqichidan sakrab o‘tib bo‘lmaydi
        $this->act($this->procurement, $request, 'send_to_management')->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
        // Xaridlar bo‘limi bo‘lim boshlig‘i o‘rniga tasdiqlay olmaydi
        $this->act($this->procurement, $request, 'approve')->assertForbidden();
        // Boshqa bo‘lim boshlig‘i — ruxsat bor, lekin doira emas
        $this->act($this->otherHead, $request, 'approve')->assertForbidden();
        // Muallif o‘z so‘rovini tasdiqlay olmaydi
        $this->act($this->staff, $request, 'approve')->assertForbidden();
        // Tizim amali qo‘lda bajarilmaydi
        $this->act($this->management, $request, 'send_to_ssc')->assertUnprocessable();
        $this->assertSame('submitted_to_head', $request->fresh()->status->value);
    }

    public function test_double_approval_returns_conflict(): void
    {
        $plan = $this->approvedPlan();
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        $this->act($this->staff, $request, 'submit')->assertOk();

        $this->act($this->head, $request, 'approve', ['expected_status' => 'submitted_to_head'])->assertOk();
        $this->act($this->head, $request, 'approve', ['expected_status' => 'submitted_to_head'])->assertStatus(409)->assertJsonPath('code', 'conflict');
        $this->assertSame(1, $request->approvals()->count());
    }

    public function test_return_requires_comment_and_resubmission_starts_over(): void
    {
        $plan = $this->approvedPlan();
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        $this->act($this->staff, $request, 'submit')->assertOk();
        $this->act($this->head, $request, 'approve')->assertOk();

        $this->act($this->procurement, $request, 'return')->assertUnprocessable()->assertJsonValidationErrors('comment');
        $this->act($this->procurement, $request, 'return', ['comment' => 'Texnik xususiyatlarni aniqlashtiring'])
            ->assertOk()->assertJsonPath('data.status', 'returned')->assertJsonPath('data.can.update', false);
        $this->actingAs($this->staff)->getJson("/api/v1/purchase-requests/{$request->id}")->assertJsonPath('data.can.update', true);

        $this->actingAs($this->staff)->putJson("/api/v1/purchase-requests/{$request->id}", ['justification' => 'Aniqlashtirildi'])->assertOk();
        $this->act($this->staff, $request, 'submit')->assertOk()->assertJsonPath('data.status', 'submitted_to_head');

        $log = ActivityLog::query()->where('action', 'purchase_request.return')->where('subject_id', $request->id)->firstOrFail();
        $this->assertSame('Texnik xususiyatlarni aniqlashtiring', $log->comment);
        $this->assertSame($this->procurement->id, $log->causer_id);
    }

    public function test_inbox_and_nav_counts_follow_scope_and_stage(): void
    {
        $plan = $this->approvedPlan();
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        $this->act($this->staff, $request, 'submit')->assertOk();

        $this->actingAs($this->head)->getJson('/api/v1/approvals/inbox')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.type', 'purchase_request')->assertJsonPath('data.0.url', "/purchase-requests/{$request->id}");
        $this->actingAs($this->head)->getJson('/api/v1/nav-counts')->assertOk()->assertJsonPath('data.inbox', 1);
        $this->actingAs($this->otherHead)->getJson('/api/v1/approvals/inbox')->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($this->procurement)->getJson('/api/v1/approvals/inbox')->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($this->staff)->getJson('/api/v1/approvals/inbox')->assertOk()->assertJsonPath('meta.total', 0);

        $this->act($this->head, $request, 'approve')->assertOk();
        $this->actingAs($this->head)->getJson('/api/v1/nav-counts')->assertJsonPath('data.inbox', 0);
        $this->actingAs($this->procurement)->getJson('/api/v1/approvals/inbox')->assertJsonPath('meta.total', 1);
        $this->actingAs($this->procurement)->getJson('/api/v1/purchase-requests?filter[inbox]=1')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_management_approval_rolls_back_when_ssc_missing(): void
    {
        $plan = $this->approvedPlan();
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        foreach ([[$this->staff, 'submit'], [$this->head, 'approve'], [$this->procurement, 'approve'], [$this->procurement, 'send_to_management']] as [$user, $action]) {
            $this->act($user, $request, $action)->assertOk();
        }
        Organization::query()->where('type', 'ssc')->update(['is_active' => false]);

        $this->act($this->management, $request, 'approve')->assertUnprocessable()->assertJsonPath('code', 'ssc_not_configured');
        $this->assertSame('management_review', $request->fresh()->status->value);
        $this->assertSame(0, ProcurementAssignment::query()->count());
        $this->assertSame(2, $request->approvals()->count());

        // Sozlamada SSC belgilansa — ishlaydi
        Organization::query()->whereKey($this->ssc->id)->update(['is_active' => true]);
        app(SettingsService::class)->set(['procurement.default_ssc_organization_id' => $this->ssc->id]);
        $this->act($this->management, $request, 'approve')->assertOk()->assertJsonPath('data.status', 'sent_to_ssc');
    }

    public function test_cancel_any_cancels_assignment(): void
    {
        $plan = $this->approvedPlan();
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        foreach ([[$this->staff, 'submit'], [$this->head, 'approve'], [$this->procurement, 'approve'], [$this->procurement, 'send_to_management'], [$this->management, 'approve']] as [$user, $action]) {
            $this->act($user, $request, $action)->assertOk();
        }
        $admin = $this->userWithRole('super_admin', ['organization_id' => $this->org->id]);

        $this->act($admin, $request, 'cancel')->assertUnprocessable()->assertJsonValidationErrors('comment');
        $this->act($admin, $request, 'cancel', ['comment' => 'Ehtiyoj qolmadi'])->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertSame('cancelled', ProcurementAssignment::query()->where('purchase_request_id', $request->id)->firstOrFail()->status->value);
    }
}
