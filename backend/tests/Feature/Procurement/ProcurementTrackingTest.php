<?php

namespace Tests\Feature\Procurement;

use App\Models\ActivityLog;
use App\Models\Organization;
use App\Models\ProcurementAssignment;
use App\Models\ProcurementStage;
use App\Models\ProcurementStageTemplate;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\Procurement\AssignmentLetterService;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PurchasingFixtures;
use Tests\TestCase;

class ProcurementTrackingTest extends TestCase
{
    use PurchasingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPurchasing();
        Storage::fake('local');
    }

    public function test_ssc_accepts_assignment_copies_stages_and_moves_request(): void
    {
        [$request, $assignment] = $this->sentToSsc();
        $templates = ProcurementStageTemplate::query()->where('is_active', true)->orderBy('sort_order')->get();

        $this->actingAs($this->sscUser)->getJson('/api/v1/procurement-assignments?filter[status]=new')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.request.number', $request->number);
        $this->actingAs($this->sscUser)->getJson('/api/v1/nav-counts')->assertJsonPath('data.procurement', 1);
        $this->actingAs($this->sscUser)->getJson("/api/v1/ssc-users?organization_id={$this->ssc->id}")
            ->assertOk()->assertJsonFragment(['id' => $this->sscUser->id]);
        $this->actingAs($this->sscUser)->getJson("/api/v1/procurement-assignments/{$assignment->id}")
            ->assertOk()->assertJsonPath('data.can.accept', true)->assertJsonPath('data.can.manage', false);

        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/accept", [
            'letter_verified' => true,
            'responsible_id' => $this->sscUser->id,
            'comment' => 'Ishga olindi',
        ])->assertOk()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.responsible.id', $this->sscUser->id)
            ->assertJsonPath('data.request.status', 'accepted_by_ssc')
            ->assertJsonPath('data.can.manage', true)
            ->assertJsonCount($templates->count(), 'data.stages');

        // Rejalashtirilgan sanalar shablon davomiyligi bo‘yicha ketma-ket
        $today = CarbonImmutable::now('Asia/Tashkent')->startOfDay();
        $stages = ProcurementStage::query()->where('procurement_assignment_id', $assignment->id)->orderBy('sort_order')->get();
        $expected = $today;
        foreach ($templates as $i => $template) {
            $expected = $expected->addDays($template->default_duration_days);
            $this->assertSame($template->name, $stages[$i]->name);
            $this->assertSame($expected->toDateString(), $stages[$i]->planned_end_date->toDateString());
            $this->assertSame($this->sscUser->id, $stages[$i]->responsible_id);
        }

        $this->assertSame('accepted_by_ssc', $request->fresh()->status->value);
        $this->assertTrue(ActivityLog::query()->where('action', 'purchase_request.accept')->where('properties->system', true)->exists());
        $this->assertTrue(ActivityLog::query()->where('action', 'procurement_assignment.accepted')->where('comment', 'Ishga olindi')->exists());

        // Takroriy qabul — 409, navbat bo‘shadi
        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/accept", ['letter_verified' => true, 'responsible_id' => $this->sscUser->id])
            ->assertStatus(409)->assertJsonPath('code', 'conflict');
        $this->actingAs($this->sscUser)->getJson('/api/v1/nav-counts')->assertJsonPath('data.procurement', 0);

        // So‘rov sahifasidagi tizim amallari foydalanuvchiga ochilmaydi
        $this->act($this->sscUser, $request, 'start')->assertForbidden();
    }

    public function test_accept_requires_ssc_scope_and_eligible_responsible(): void
    {
        [, $assignment] = $this->sentToSsc();
        $otherSsc = Organization::factory()->create(['type' => 'ssc']);
        $outsider = $this->userWithRole('ssc_specialist', ['organization_id' => $otherSsc->id]);

        $this->actingAs($outsider)->getJson("/api/v1/procurement-assignments/{$assignment->id}")->assertForbidden();
        $this->actingAs($outsider)->getJson('/api/v1/procurement-assignments')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($outsider)->postJson("/api/v1/procurement-assignments/{$assignment->id}/accept", ['letter_verified' => true, 'responsible_id' => $outsider->id])->assertForbidden();
        $this->actingAs($outsider)->getJson("/api/v1/ssc-users?organization_id={$this->ssc->id}")->assertForbidden();
        $this->actingAs($this->procurement)->postJson("/api/v1/procurement-assignments/{$assignment->id}/accept", ['letter_verified' => true, 'responsible_id' => $this->sscUser->id])->assertForbidden();

        // Mas’ul — faqat shu SSC xarid mutaxassisi (barcha huquqli administrator ham emas)
        $admin = $this->userWithRole('super_admin', ['organization_id' => $this->org->id]);
        $this->actingAs($this->sscUser)->getJson("/api/v1/ssc-users?organization_id={$this->ssc->id}")
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonMissing(['id' => $admin->id]);
        foreach ([$this->staff->id, $outsider->id, $admin->id] as $wrong) {
            $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/accept", ['letter_verified' => true, 'responsible_id' => $wrong])
                ->assertUnprocessable()->assertJsonValidationErrors('responsible_id');
        }
        $this->assertSame('new', $assignment->fresh()->status->value);
        $this->assertSame(0, ProcurementStage::query()->count());

        // So‘rov egasi topshiriqni ko‘radi, lekin boshqara olmaydi
        $this->actingAs($this->staff)->getJson("/api/v1/procurement-assignments/{$assignment->id}")
            ->assertOk()->assertJsonPath('data.can.accept', false)->assertJsonPath('data.can.view_request', true);
    }

    public function test_stage_updates_log_history_and_start_procurement(): void
    {
        [$request, $assignment] = $this->accepted();
        [$first, $second] = $this->stages($assignment);
        $today = CarbonImmutable::now('Asia/Tashkent')->toDateString();

        $this->actingAs($this->staff)->putJson("/api/v1/procurement-stages/{$first->id}", ['status' => 'in_progress'])->assertForbidden();

        $this->actingAs($this->sscUser)->putJson("/api/v1/procurement-stages/{$first->id}", ['status' => 'in_progress'])
            ->assertOk()->assertJsonPath('data.status', 'in_progress')->assertJsonPath('data.started_at', $today);
        $this->assertSame('in_progress', $assignment->fresh()->status->value);
        $this->assertSame('in_procurement', $request->fresh()->status->value);

        $this->actingAs($this->sscUser)->putJson("/api/v1/procurement-stages/{$first->id}", ['status' => 'completed', 'comment' => 'Hujjat qabul qilindi'])
            ->assertOk()->assertJsonPath('data.actual_end_date', $today)->assertJsonPath('data.is_done', true);

        // Validatsiya: kelajakdagi sana, tugash < boshlanish, sababsiz o‘tkazib yuborish
        $tomorrow = CarbonImmutable::parse($today)->addDay()->toDateString();
        $yesterday = CarbonImmutable::parse($today)->subDay()->toDateString();
        $this->actingAs($this->sscUser)->putJson("/api/v1/procurement-stages/{$second->id}", ['status' => 'completed', 'actual_end_date' => $tomorrow])
            ->assertUnprocessable()->assertJsonValidationErrors('actual_end_date');
        $this->actingAs($this->sscUser)->putJson("/api/v1/procurement-stages/{$second->id}", ['status' => 'completed', 'started_at' => $today, 'actual_end_date' => $yesterday])
            ->assertUnprocessable()->assertJsonValidationErrors('actual_end_date');
        $this->actingAs($this->sscUser)->putJson("/api/v1/procurement-stages/{$second->id}", ['status' => 'skipped'])
            ->assertUnprocessable()->assertJsonValidationErrors('comment');
        $this->actingAs($this->sscUser)->putJson("/api/v1/procurement-stages/{$second->id}", ['status' => 'skipped', 'comment' => 'Mas’ul qabulda biriktirilgan'])
            ->assertOk()->assertJsonPath('data.status', 'skipped');

        // Faqat sanani o‘zgartirish — «updated» yozuvi, o‘zgarish tafsiloti bilan
        $third = $this->stages($assignment)[2];
        $newPlanned = CarbonImmutable::parse($today)->addDays(20)->toDateString();
        $this->actingAs($this->sscUser)->putJson("/api/v1/procurement-stages/{$third->id}", ['status' => 'pending', 'planned_end_date' => $newPlanned])
            ->assertOk()->assertJsonPath('data.planned_end_date', $newPlanned);

        $logs = $this->actingAs($this->staff)->getJson("/api/v1/procurement-stages/{$first->id}/logs")->assertOk()->json('data');
        $this->assertCount(2, $logs);
        $this->assertSame(['in_progress', 'completed'], [$logs[0]['old_status'], $logs[0]['new_status']]);
        $this->assertSame('Hujjat qabul qilindi', $logs[0]['comment']);
        $thirdLog = $this->actingAs($this->sscUser)->getJson("/api/v1/procurement-stages/{$third->id}/logs")->json('data.0');
        $this->assertSame('updated', $thirdLog['action']);
        $this->assertSame($newPlanned, $thirdLog['changes']['planned_end_date'][1]);

        // So‘rovning umumiy timeline’ida bosqich o‘zgarishlari va tizim amallari bor
        $actions = collect($this->actingAs($this->staff)->getJson("/api/v1/purchase-requests/{$request->id}/timeline")->assertOk()->json('data'))->pluck('action');
        foreach (['procurement_assignment.accepted', 'purchase_request.accept', 'procurement_stage.started', 'purchase_request.start', 'procurement_stage.completed', 'procurement_stage.skipped', 'procurement_stage.updated'] as $action) {
            $this->assertContains($action, $actions, $action);
        }
    }

    public function test_overdue_stage_shows_delay_days_and_filters(): void
    {
        [, $assignment] = $this->accepted();
        $first = $this->stages($assignment)[0];
        $threeDaysAgo = CarbonImmutable::now('Asia/Tashkent')->subDays(3)->toDateString();

        $this->actingAs($this->sscUser)->putJson("/api/v1/procurement-stages/{$first->id}", ['status' => 'in_progress', 'planned_end_date' => $threeDaysAgo])
            ->assertOk()->assertJsonPath('data.delay_days', 3)->assertJsonPath('data.is_overdue', true);

        $this->actingAs($this->sscUser)->getJson('/api/v1/procurement-assignments?filter[overdue]=1')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.stages_overdue', 1)
            ->assertJsonPath('data.0.current_stage', $first->name);

        // Yakunlangan bosqich: kechikish haqiqiy tugash sanasi bo‘yicha qoladi, ammo «muddati o‘tgan» ro‘yxatdan chiqadi
        $this->actingAs($this->sscUser)->putJson("/api/v1/procurement-stages/{$first->id}", ['status' => 'completed'])
            ->assertOk()->assertJsonPath('data.delay_days', 3);
        $this->actingAs($this->sscUser)->getJson('/api/v1/procurement-assignments?filter[overdue]=1')->assertJsonCount(0, 'data');
    }

    public function test_complete_requires_all_stages_done(): void
    {
        [$request, $assignment] = $this->accepted();

        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/complete")
            ->assertUnprocessable()->assertJsonPath('code', 'stages_not_finished');

        foreach ($this->stages($assignment) as $stage) {
            $this->actingAs($this->sscUser)->putJson("/api/v1/procurement-stages/{$stage->id}", ['status' => 'completed'])->assertOk();
        }
        $this->actingAs($this->sscUser)->getJson("/api/v1/procurement-assignments/{$assignment->id}")->assertJsonPath('data.can.complete', true);
        $this->actingAs($this->staff)->postJson("/api/v1/procurement-assignments/{$assignment->id}/complete")->assertForbidden();

        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/complete", ['comment' => 'Tovar qabul qilindi'])
            ->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.request.status', 'completed')
            ->assertJsonPath('data.can.manage', false)->assertJsonPath('data.can.attach', false);
        $this->assertNotNull($request->fresh()->completed_at);

        $stage = $this->stages($assignment)[0];
        $this->actingAs($this->sscUser)->putJson("/api/v1/procurement-stages/{$stage->id}", ['status' => 'pending'])
            ->assertUnprocessable()->assertJsonPath('code', 'assignment_not_active');
        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/complete")->assertUnprocessable();
    }

    public function test_change_responsible_moves_open_stages(): void
    {
        [, $assignment] = $this->accepted();
        $colleague = $this->userWithRole('ssc_specialist', ['organization_id' => $this->ssc->id]);
        $first = $this->stages($assignment)[0];
        $this->actingAs($this->sscUser)->putJson("/api/v1/procurement-stages/{$first->id}", ['status' => 'completed'])->assertOk();

        $this->actingAs($this->sscUser)->putJson("/api/v1/procurement-assignments/{$assignment->id}/responsible", ['responsible_id' => $colleague->id, 'comment' => 'Ta’til'])
            ->assertOk()->assertJsonPath('data.responsible.id', $colleague->id);

        $stages = $this->stages($assignment);
        $this->assertSame($this->sscUser->id, $stages[0]->responsible_id, 'Yakunlangan bosqich mas’uli tarixda qoladi');
        $this->assertSame($colleague->id, $stages[1]->responsible_id);
        $this->assertTrue(ActivityLog::query()->where('action', 'procurement_assignment.responsible_changed')->where('comment', 'Ta’til')->exists());
    }

    public function test_stage_documents_comments_and_download_permissions(): void
    {
        [$request, $assignment] = $this->accepted();
        $stage = $this->stages($assignment)[0];
        $stranger = $this->userWithRole('department_staff', ['organization_id' => Organization::factory()->create()->id]);

        $upload = fn (User $user, string $type = 'commercial_offer') => $this->actingAs($user)->post("/api/v1/procurement-stages/{$stage->id}/attachments", [
            'file' => UploadedFile::fake()->create('taklif.pdf', 50, 'application/pdf'),
            'document_type' => $type,
        ]);
        $upload($this->staff)->assertForbidden();
        $upload($this->sscUser, 'assignment_letter')->assertUnprocessable()->assertJsonValidationErrors('document_type');
        $id = $upload($this->sscUser)->assertCreated()->json('data.id');

        $this->actingAs($this->staff)->get("/api/v1/attachments/{$id}/download")->assertOk();
        $this->actingAs($stranger)->get("/api/v1/attachments/{$id}/download")->assertForbidden();

        $this->actingAs($this->staff)->postJson("/api/v1/procurement-stages/{$stage->id}/comments", ['body' => 'Qachon tugaydi?'])->assertCreated();
        $this->actingAs($stranger)->getJson("/api/v1/procurement-stages/{$stage->id}/comments")->assertForbidden();

        $this->actingAs($this->sscUser)->getJson("/api/v1/procurement-assignments/{$assignment->id}")
            ->assertJsonPath('data.stages.0.attachments_count', 1)->assertJsonPath('data.stages.0.comments_count', 1);

        $actions = collect($this->actingAs($this->staff)->getJson("/api/v1/purchase-requests/{$request->id}/timeline")->json('data'))->pluck('action');
        $this->assertContains('attachment.uploaded', $actions);
        $this->assertContains('comment.created', $actions);
    }

    public function test_letter_endpoint_and_regeneration_rights(): void
    {
        [, $assignment] = $this->sentToSsc();
        // Yangi oqimda tizim xati yaratilmaydi; eski (rahbar tasdig‘idan o‘tgan) topshiriqdagi kabi xat qo‘lda yaratiladi
        $this->actingAs($this->sscUser)->get("/api/v1/procurement-assignments/{$assignment->id}/letter")->assertNotFound();
        $letter = app(AssignmentLetterService::class)->generate($assignment, $this->procurement);

        $response = $this->actingAs($this->sscUser)->get("/api/v1/procurement-assignments/{$assignment->id}/letter")->assertOk();
        $this->assertStringStartsWith('%PDF', $response->streamedContent());

        // Rasmiy xatni qo‘lda almashtirib yoki o‘chirib bo‘lmaydi
        $this->actingAs($this->sscUser)->post("/api/v1/attachments/{$letter->id}/replace", [
            'file' => UploadedFile::fake()->create('soxta.pdf', 10, 'application/pdf'),
        ])->assertForbidden();

        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/letter/regenerate")->assertForbidden();
        $this->actingAs($this->procurement)->postJson("/api/v1/procurement-assignments/{$assignment->id}/letter/regenerate")
            ->assertOk()->assertJsonPath('data.letter.version', 2);
        $this->assertFalse($letter->fresh()->is_current);
        $this->assertTrue(ActivityLog::query()->where('action', 'attachment.regenerated')->exists());
    }

    public function test_stage_templates_admin_crud_and_reorder_affect_only_new_assignments(): void
    {
        $admin = $this->userWithRole('super_admin', ['organization_id' => $this->org->id]);
        [, $old] = $this->accepted();
        $oldCount = ProcurementStage::query()->where('procurement_assignment_id', $old->id)->count();

        $this->actingAs($this->sscUser)->getJson('/api/v1/procurement-stage-templates')->assertOk();
        $this->actingAs($this->sscUser)->postJson('/api/v1/procurement-stage-templates', ['name' => 'X', 'default_duration_days' => 1])->assertForbidden();

        $created = $this->actingAs($admin)->postJson('/api/v1/procurement-stage-templates', ['name' => 'Bank kafolati', 'default_duration_days' => 2])
            ->assertCreated()->json('data');
        $this->actingAs($admin)->postJson('/api/v1/procurement-stage-templates', ['name' => '', 'default_duration_days' => 500])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'default_duration_days']);

        $ids = ProcurementStageTemplate::query()->orderBy('sort_order')->pluck('id')->all();
        $first = array_shift($ids);
        $this->actingAs($admin)->postJson('/api/v1/procurement-stage-templates/reorder', ['ids' => array_slice($ids, 1)])
            ->assertUnprocessable()->assertJsonValidationErrors('ids');
        $this->actingAs($admin)->postJson('/api/v1/procurement-stage-templates/reorder', ['ids' => [...$ids, $first]])
            ->assertOk()->assertJsonPath('data.0.id', $ids[0]);

        $this->actingAs($admin)->putJson("/api/v1/procurement-stage-templates/{$first}", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->actingAs($admin)->deleteJson("/api/v1/procurement-stage-templates/{$ids[0]}")->assertOk();

        // Mavjud topshiriq bosqichlari o‘zgarmaydi (E4)
        $this->assertSame($oldCount, ProcurementStage::query()->where('procurement_assignment_id', $old->id)->count());

        [, $new] = $this->accepted();
        $names = ProcurementStage::query()->where('procurement_assignment_id', $new->id)->orderBy('sort_order')->pluck('name');
        $this->assertCount($oldCount - 1, $names, '+1 yangi, −1 nofaol, −1 o‘chirilgan');
        $this->assertSame('Bank kafolati', $names->last());
        $this->assertNotContains(ProcurementStageTemplate::query()->find($first)->name, $names);
        $this->assertSame($created['id'], ProcurementStage::query()->where('procurement_assignment_id', $new->id)->orderByDesc('sort_order')->value('template_id'));
    }

    /** @return array{0: PurchaseRequest, 1: ProcurementAssignment} */
    private function sentToSsc(): array
    {
        $plan = $this->approvedPlan([['10', '1500000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);
        $this->act($this->staff, $request, 'submit')->assertOk();
        $this->act($this->head, $request, 'approve')->assertOk();
        $this->act($this->procurement, $request, 'approve')->assertOk();
        $this->sendToSsc($request)->assertOk()->assertJsonPath('data.status', 'sent_to_ssc');

        return [$request->fresh(), ProcurementAssignment::query()->where('purchase_request_id', $request->id)->firstOrFail()];
    }

    /** @return array{0: PurchaseRequest, 1: ProcurementAssignment} */
    private function accepted(): array
    {
        [$request, $assignment] = $this->sentToSsc();
        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/accept", ['letter_verified' => true, 'responsible_id' => $this->sscUser->id])->assertOk();

        return [$request->fresh(), $assignment->fresh()];
    }

    /** @return Collection<int, ProcurementStage> */
    private function stages(ProcurementAssignment $assignment)
    {
        return ProcurementStage::query()->where('procurement_assignment_id', $assignment->id)->orderBy('sort_order')->get();
    }
}
