<?php

namespace Tests\Feature\PurchaseRequest;

use App\Enums\AssignmentStatus;
use App\Models\ActivityLog;
use App\Models\AnnualPlan;
use App\Models\Approval;
use App\Models\Attachment;
use App\Models\NotificationPreference;
use App\Models\Permission;
use App\Models\ProcurementAssignment;
use App\Models\PurchaseRequest;
use App\Models\RequestStatus;
use App\Models\Role;
use App\Models\WorkflowTransition;
use App\Services\Purchasing\EdoLetterService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\PurchasingFixtures;
use Tests\TestCase;

/** Rahbar bosqichi o‘rniga: xaridlar bo‘limi kelishgach, bo‘lim boshlig‘i EDO xati bilan so‘rovni SSCga yuboradi. */
class SendToSscTest extends TestCase
{
    use PurchasingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPurchasing();
        Storage::fake('local');
    }

    public function test_head_sends_agreed_request_with_edo_files_to_ssc(): void
    {
        $request = $this->agreedRequest();
        $today = now('Asia/Tashkent')->toDateString();

        $r = $this->sendToSsc($request, overrides: ['files' => [
            UploadedFile::fake()->create('xat.pdf', 100, 'application/pdf'),
            UploadedFile::fake()->create('ilova.xlsx', 50, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
        ]]);

        $r->assertOk()
            ->assertJsonPath('data.status', 'sent_to_ssc')
            ->assertJsonPath('data.assignment.status', 'new')
            ->assertJsonPath('data.assignment.ssc_organization.id', $this->ssc->id)
            ->assertJsonPath('data.edo_letter.number', '01-12/345')
            ->assertJsonPath('data.edo_letter.date', $today)
            ->assertJsonCount(2, 'data.edo_letter.files')
            ->assertJsonPath('data.edo_letter.files.0.original_name', 'xat.pdf')
            ->assertJsonPath('data.edo_letter.files.1.original_name', 'ilova.xlsx')
            ->assertJsonCount(2, 'data.approvals') // department_head, procurement — rahbar yo‘q
            ->assertJsonPath('data.approvals.0.stage', 'department_head')
            ->assertJsonPath('data.approvals.1.stage', 'procurement');

        $assignment = ProcurementAssignment::query()->where('purchase_request_id', $request->id)->firstOrFail();
        $this->assertMatchesRegularExpression('/^TX-\d{4}-\d{5}$/', $assignment->number);
        $this->assertSame('01-12/345', $assignment->letter_number);
        $this->assertSame($today, $assignment->letter_date->toDateString());
        $this->assertFalse(Attachment::query()->where('document_type', 'assignment_letter')->exists(), 'Tizim PDF xati endi yaratilmaydi');

        $fileId = $r->json('data.edo_letter.files.0.id');
        $this->assertSame("/attachments/{$fileId}/download", $r->json('data.edo_letter.files.0.download_url'));
        $this->assertSame(2, Attachment::query()->where('attachable_type', 'purchase_request')->where('attachable_id', $request->id)
            ->where('document_type', 'edo_letter')->where('is_current', true)->count());
        $this->actingAs($this->sscUser)->get("/api/v1/attachments/{$fileId}/download")->assertOk();
        $this->actingAs($this->otherHead)->get("/api/v1/attachments/{$fileId}/download")->assertForbidden();

        $actions = collect($this->actingAs($this->staff)->getJson("/api/v1/purchase-requests/{$request->id}/timeline")->assertOk()->json('data'))->pluck('action');
        $this->assertContains('purchase_request.send_to_ssc', $actions);
        $this->assertContains('procurement_assignment.created', $actions);
        $this->assertSame(2, $actions->filter(fn ($a) => $a === 'attachment.uploaded')->count());

        // Ikkinchi yuborish urinishi (ikki marta bosish) — o‘tish yo‘q, topshiriq bitta
        $this->sendToSsc($request)->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
        $this->assertSame(1, ProcurementAssignment::query()->count());
        $this->assertSame(2, Attachment::query()->where('document_type', 'edo_letter')->count());
    }

    public function test_send_validates_files_number_and_date(): void
    {
        $request = $this->agreedRequest();
        $pdf = fn (string $name = 'xat.pdf', int $kb = 100) => UploadedFile::fake()->create($name, $kb, 'application/pdf');

        $this->sendToSsc($request, overrides: ['files' => []])->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->sendToSsc($request, overrides: ['letter_number' => ''])->assertUnprocessable()->assertJsonValidationErrors('letter_number');
        $this->sendToSsc($request, overrides: ['letter_number' => str_repeat('1', 101)])->assertUnprocessable()->assertJsonValidationErrors('letter_number');
        $this->sendToSsc($request, overrides: ['letter_date' => now('Asia/Tashkent')->addDay()->toDateString()])
            ->assertUnprocessable()->assertJsonValidationErrors('letter_date');
        $this->sendToSsc($request, overrides: ['letter_date' => '20.12.2026'])->assertUnprocessable()->assertJsonValidationErrors('letter_date');
        $this->sendToSsc($request, overrides: ['files' => array_map(fn ($i) => $pdf("xat-{$i}.pdf", 10), range(1, 11))])
            ->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->sendToSsc($request, overrides: ['files' => [UploadedFile::fake()->create('dastur.exe', 10, 'application/x-msdownload')]])
            ->assertUnprocessable()->assertJsonValidationErrors('files.0');
        // Har biri ruxsat etilgan hajmda, lekin jami 27 000 KB > 25 600 KB (nginx/PHP chegarasi)
        $this->sendToSsc($request, overrides: ['files' => [$pdf('a.pdf', 9000), $pdf('b.pdf', 9000), $pdf('c.pdf', 9000)]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('files')
            ->assertJsonPath('errors.files.0', 'EDO fayllarining jami hajmi 25 MB dan oshmasligi kerak.');

        $this->assertSame('procurement_agreed', $request->fresh()->status->value);
        $this->assertSame(0, ProcurementAssignment::query()->count());
        $this->assertSame(0, Attachment::query()->where('document_type', 'edo_letter')->count());

        // Umumiy o‘tish endpointi orqali fayllarsiz yuborib bo‘lmaydi
        $this->act($this->head, $request, 'send_to_ssc')->assertUnprocessable()->assertJsonPath('code', 'edo_letter_required');
        $this->assertSame('procurement_agreed', $request->fresh()->status->value);
    }

    public function test_only_own_department_head_can_send(): void
    {
        $request = $this->agreedRequest();

        $this->sendToSsc($request, $this->procurement)->assertForbidden();
        $this->sendToSsc($request, $this->otherHead)->assertForbidden();
        $this->sendToSsc($request, $this->staff)->assertForbidden();

        $this->assertSame('procurement_agreed', $request->fresh()->status->value);
        $this->assertSame(0, ProcurementAssignment::query()->count());
        $this->assertSame(0, Attachment::query()->where('document_type', 'edo_letter')->count());

        // Amal tugmasi faqat bo‘lim boshlig‘iga ko‘rinadi
        $this->actingAs($this->head)->getJson("/api/v1/purchase-requests/{$request->id}")
            ->assertOk()->assertJsonFragment(['action' => 'send_to_ssc']);
        $this->actingAs($this->procurement)->getJson("/api/v1/purchase-requests/{$request->id}")
            ->assertOk()->assertJsonMissing(['action' => 'send_to_ssc']);
    }

    public function test_resend_after_ssc_return_reopens_same_assignment_with_new_files(): void
    {
        $request = $this->agreedRequest();
        $this->sendToSsc($request)->assertOk();
        $assignment = ProcurementAssignment::query()->where('purchase_request_id', $request->id)->firstOrFail();
        $oldFileId = Attachment::query()->where('document_type', 'edo_letter')->value('id');
        // SSC qaytargan holat (return_from_ssc amalining o‘zi — keyingi vazifada): topshiriq bekor, so‘rov EDO xati bosqichida
        $assignment->update(['status' => AssignmentStatus::Cancelled, 'due_date' => '2020-01-01']);
        PurchaseRequest::query()->whereKey($request->id)->update(['status' => 'procurement_agreed']);

        $this->sendToSsc($request, overrides: [
            'files' => [UploadedFile::fake()->create('togri-xat.pdf', 40, 'application/pdf'), UploadedFile::fake()->create('ilova.pdf', 20, 'application/pdf')],
            'letter_number' => '01-12/400',
        ])->assertOk()
            ->assertJsonPath('data.status', 'sent_to_ssc')
            ->assertJsonPath('data.assignment.number', $assignment->number)
            ->assertJsonPath('data.assignment.status', 'new')
            ->assertJsonPath('data.edo_letter.number', '01-12/400')
            ->assertJsonCount(2, 'data.edo_letter.files')
            ->assertJsonPath('data.edo_letter.files.0.original_name', 'togri-xat.pdf');

        $this->assertSame(1, ProcurementAssignment::query()->count());
        $fresh = $assignment->fresh();
        $this->assertSame('01-12/400', $fresh->letter_number);
        $this->assertSame(now('Asia/Tashkent')->addDays(30)->toDateString(), $fresh->due_date->toDateString());
        $this->assertFalse(Attachment::query()->findOrFail($oldFileId)->is_current, 'Oldingi to‘plam tarixda qoladi');
        $this->assertTrue(ActivityLog::query()->where('action', 'procurement_assignment.reopened')->where('subject_id', $assignment->id)->exists());

        // Faol topshiriq turganda qayta ochilmaydi, fayllar to‘plami o‘zgarmaydi
        PurchaseRequest::query()->whereKey($request->id)->update(['status' => 'procurement_agreed']);
        $this->sendToSsc($request)->assertUnprocessable()->assertJsonPath('code', 'assignment_exists');
        $this->assertSame(2, Attachment::query()->where('document_type', 'edo_letter')->where('is_current', true)->count());
    }

    public function test_management_step_is_removed(): void
    {
        $request = $this->agreedRequest();

        $this->act($this->procurement, $request, 'send_to_management')->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
        $this->assertFalse(WorkflowTransition::query()->where('entity', 'purchase_request')
            ->where(fn ($q) => $q->where('action', 'send_to_management')->orWhereIn('from_status', ['management_review', 'management_approved']))->exists());
        $this->assertFalse(Permission::query()->where('name', 'purchase_requests.approve_management')->exists());
        $this->assertTrue(WorkflowTransition::query()->where('entity', 'purchase_request')->where('from_status', 'sent_to_ssc')
            ->where('action', 'return_from_ssc')->where('to_status', 'procurement_agreed')->where('requires_comment', true)->exists());
    }

    public function test_edo_files_cannot_be_uploaded_or_deleted_manually(): void
    {
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $draft = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);

        $this->actingAs($this->staff)->post("/api/v1/purchase-requests/{$draft->id}/attachments", [
            'file' => UploadedFile::fake()->create('xat.pdf', 10, 'application/pdf'),
            'document_type' => 'edo_letter',
        ])->assertUnprocessable()->assertJsonValidationErrors('document_type');

        // Tahrirlanadigan so‘rovda o‘zi yuklagan bo‘lsa ham — EDO fayli qo‘lda o‘chirilmaydi
        $own = app(EdoLetterService::class)->store($draft, [UploadedFile::fake()->create('xat.pdf', 10, 'application/pdf')], $this->staff)->first();
        $this->actingAs($this->staff)->deleteJson("/api/v1/attachments/{$own->id}")->assertForbidden();
        $this->assertFalse($own->fresh()->trashed());

        $request = $this->agreedRequest();
        $sent = $this->sendToSsc($request)->assertOk()->json('data.edo_letter.files.0.id');
        $this->actingAs($this->head)->deleteJson("/api/v1/attachments/{$sent}")->assertForbidden();
        $this->assertNotNull(Attachment::query()->find($sent));
    }

    public function test_migration_moves_requests_waiting_for_management(): void
    {
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $waiting = $this->agreedRequest($plan);
        $approvedWithAssignment = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        $this->advanceToSsc($approvedWithAssignment);
        $approvedWithout = $this->agreedRequest($plan);
        PurchaseRequest::query()->whereKey($waiting->id)->update(['status' => 'management_review']);
        PurchaseRequest::query()->whereIn('id', [$approvedWithAssignment->id, $approvedWithout->id])->update(['status' => 'management_approved']);
        $managementApproval = Approval::create([
            'approvable_type' => 'purchase_request', 'approvable_id' => $waiting->id, 'stage' => 'management',
            'decision' => 'approved', 'user_id' => $this->management->id, 'comment' => 'Eski tasdiq',
        ]);
        $this->restoreManagementStep();
        Role::findByName('management', 'web')->update(['description' => 'Monitoring va rahbar tasdig‘i']);

        $migration = require database_path('migrations/2026_12_20_000200_replace_management_step_with_edo_letter.php');
        $migration->up();

        $this->assertSame('procurement_agreed', $waiting->fresh()->status->value);
        $this->assertSame('sent_to_ssc', $approvedWithAssignment->fresh()->status->value);
        $this->assertSame('procurement_agreed', $approvedWithout->fresh()->status->value);

        $log = ActivityLog::query()->where('action', 'purchase_request.management_step_removed')->where('subject_id', $waiting->id)->firstOrFail();
        $this->assertSame('purchase_request', $log->subject_type);
        $this->assertSame(['purchase_request', $waiting->id], [$log->context_type, $log->context_id]);
        $this->assertSame(['management_review', 'procurement_agreed'], [$log->old_status, $log->new_status]);
        $this->assertTrue($log->properties['system']);
        $this->assertNull($log->causer_id);
        $moved = ActivityLog::query()->where('action', 'purchase_request.management_step_removed')->get()->keyBy('subject_id');
        $this->assertSame(['management_approved', 'sent_to_ssc'], [$moved[$approvedWithAssignment->id]->old_status, $moved[$approvedWithAssignment->id]->new_status]);
        $this->assertSame(['management_approved', 'procurement_agreed'], [$moved[$approvedWithout->id]->old_status, $moved[$approvedWithout->id]->new_status]);

        $this->assertFalse(WorkflowTransition::query()->where('entity', 'purchase_request')
            ->where(fn ($q) => $q->where('action', 'send_to_management')->orWhereIn('from_status', ['management_review', 'management_approved']))->exists());
        $this->assertSame('purchase_requests.send_to_ssc', WorkflowTransition::query()->where('entity', 'purchase_request')
            ->where('from_status', 'procurement_agreed')->where('action', 'send_to_ssc')->value('permission'));
        $this->assertTrue(WorkflowTransition::query()->where('entity', 'purchase_request')->where('from_status', 'sent_to_ssc')->where('action', 'return_from_ssc')->exists());
        $this->assertFalse(Permission::query()->where('name', 'purchase_requests.approve_management')->exists());
        $this->assertTrue(Role::findByName('department_head', 'web')->hasPermissionTo('purchase_requests.send_to_ssc'));
        $this->assertTrue(Role::findByName('super_admin', 'web')->hasPermissionTo('purchase_requests.send_to_ssc'));
        $this->assertSame('Xaridlar kelishgan — EDO xati kutilmoqda', RequestStatus::query()->find('procurement_agreed')->name);
        $this->assertFalse(NotificationPreference::query()->where('event', 'request.awaiting_management')->exists());
        $this->assertSame('Monitoring va hisobotlar', Role::findByName('management', 'web')->description);
        $this->assertNotNull($managementApproval->fresh(), 'Eski rahbar tasdiqlari tarixda qoladi');

        // Qayta ishga tushirish xavfsiz: dublikat yo‘q, sozlangan nom saqlanadi
        RequestStatus::query()->find('procurement_agreed')->update(['name' => 'Maxsus nom']);
        Role::findByName('management', 'web')->update(['description' => 'Maxsus tavsif']);
        $migration->up();
        $this->assertSame('Maxsus tavsif', Role::findByName('management', 'web')->description);
        $this->assertSame(1, WorkflowTransition::query()->where('entity', 'purchase_request')->where('from_status', 'procurement_agreed')->where('action', 'send_to_ssc')->count());
        $this->assertSame(1, WorkflowTransition::query()->where('entity', 'purchase_request')->where('from_status', 'sent_to_ssc')->where('action', 'return_from_ssc')->count());
        $this->assertSame(3, ActivityLog::query()->where('action', 'purchase_request.management_step_removed')->count());
        $this->assertSame('Maxsus nom', RequestStatus::query()->find('procurement_agreed')->name);
    }

    private function agreedRequest(?AnnualPlan $plan = null): PurchaseRequest
    {
        $plan ??= $this->approvedPlan([['10', '1000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        $this->act($this->staff, $request, 'submit')->assertOk();
        $this->act($this->head, $request, 'approve')->assertOk();
        $this->act($this->procurement, $request, 'approve')->assertOk()->assertJsonPath('data.status', 'procurement_agreed');

        return $request->fresh();
    }

    /** Migratsiyadan oldingi (eski o‘rnatish) holati: rahbar ruxsati va o‘tishlari bor, EDO ruxsati va o‘tishlari yo‘q. */
    private function restoreManagementStep(): void
    {
        Permission::query()->where('name', 'purchase_requests.send_to_ssc')->delete();
        WorkflowTransition::query()->where('entity', 'purchase_request')
            ->where(fn ($q) => $q->where(['from_status' => 'procurement_agreed', 'action' => 'send_to_ssc'])->orWhere(['from_status' => 'sent_to_ssc', 'action' => 'return_from_ssc']))
            ->delete();

        $permission = Permission::query()->create(['name' => 'purchase_requests.approve_management', 'guard_name' => 'web', 'label' => 'So‘rovni rahbariyat sifatida tasdiqlash', 'group' => 'purchase_requests']);
        Role::findByName('management', 'web')->givePermissionTo($permission);
        foreach ([
            ['procurement_agreed', 'send_to_management', 'management_review', 'purchase_requests.review_procurement', false],
            ['management_review', 'approve', 'management_approved', 'purchase_requests.approve_management', false],
            ['management_review', 'return', 'returned', 'purchase_requests.approve_management', true],
            ['management_review', 'reject', 'rejected', 'purchase_requests.approve_management', true],
            ['management_approved', 'send_to_ssc', 'sent_to_ssc', null, false],
            ['management_review', 'cancel', 'cancelled', 'purchase_requests.cancel_any', true],
            ['management_approved', 'cancel', 'cancelled', 'purchase_requests.cancel_any', true],
        ] as [$from, $action, $to, $perm, $comment]) {
            WorkflowTransition::query()->create(['entity' => 'purchase_request', 'from_status' => $from, 'action' => $action, 'to_status' => $to,
                'permission' => $perm, 'requires_comment' => $comment, 'label' => $action, 'sort_order' => 50]);
        }
        RequestStatus::query()->find('procurement_agreed')->update(['name' => 'Xaridlar bo‘limi kelishgan']);
        NotificationPreference::query()->create(['user_id' => $this->management->id, 'event' => 'request.awaiting_management', 'via_database' => false, 'via_telegram' => false]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
