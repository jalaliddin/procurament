<?php

namespace Tests\Feature\Documents;

use App\Models\AnnualPlan;
use App\Models\Attachment;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentsTest extends TestCase
{
    private User $staff;

    private User $head;

    private User $outsider;

    private AnnualPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $org = $this->organization();
        $dept = $this->department($org);
        $this->staff = $this->userWithRole('department_staff', ['organization_id' => $org->id, 'department_id' => $dept->id]);
        $this->head = $this->userWithRole('department_head', ['organization_id' => $org->id, 'department_id' => $dept->id]);
        $this->outsider = $this->userWithRole('department_head', ['organization_id' => $org->id, 'department_id' => $this->department($org)->id]);
        $this->plan = AnnualPlan::factory()->create(['department_id' => $dept->id, 'created_by' => $this->staff->id]);
    }

    private function upload(User $user, ?UploadedFile $file = null, string $type = 'technical_spec')
    {
        return $this->actingAs($user)->post("/api/v1/annual-plans/{$this->plan->id}/attachments", [
            'file' => $file ?? UploadedFile::fake()->create('TZ printer.pdf', 120, 'application/pdf'),
            'document_type' => $type,
        ]);
    }

    public function test_upload_list_and_download_with_authorization(): void
    {
        $attachment = $this->upload($this->staff)->assertCreated()
            ->assertJsonPath('data.title', 'TZ printer')
            ->assertJsonPath('data.document_type_label', 'Texnik topshiriq')
            ->assertJsonPath('data.version', 1)
            ->json('data');

        $stored = Attachment::find($attachment['id']);
        Storage::disk('local')->assertExists($stored->path);
        $this->assertStringStartsWith('attachments/annual_plan/', $stored->path);

        $this->actingAs($this->head)->getJson("/api/v1/annual-plans/{$this->plan->id}/attachments")->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.can_delete', false);
        $this->actingAs($this->staff)->getJson("/api/v1/annual-plans/{$this->plan->id}/attachments")->assertJsonPath('data.0.can_delete', true);
        $this->actingAs($this->head)->get("/api/v1/attachments/{$attachment['id']}/download")->assertOk()->assertDownload('TZ printer.pdf');

        // Boshqa bo‘lim: ro‘yxat, yuklab olish va yuklash taqiqlangan (IDOR)
        $this->actingAs($this->outsider)->getJson("/api/v1/annual-plans/{$this->plan->id}/attachments")->assertForbidden();
        $this->actingAs($this->outsider)->get("/api/v1/attachments/{$attachment['id']}/download")->assertForbidden();
        $this->upload($this->outsider)->assertForbidden();
        // Fayl yo‘li javobda oshkor qilinmaydi
        $this->assertArrayNotHasKey('path', $attachment);
    }

    public function test_file_type_size_and_document_type_validation(): void
    {
        $this->upload($this->staff, UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload'))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload($this->staff, UploadedFile::fake()->create('katta.pdf', 25 * 1024, 'application/pdf'))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload($this->staff, null, 'unknown_type')->assertUnprocessable()->assertJsonValidationErrors('document_type');
    }

    public function test_replace_creates_new_version_and_delete_restores_previous(): void
    {
        $v1 = $this->upload($this->staff)->json('data');
        $v2 = $this->actingAs($this->staff)->post("/api/v1/attachments/{$v1['id']}/replace", ['file' => UploadedFile::fake()->create('TZ v2.pdf', 50, 'application/pdf')])
            ->assertCreated()->assertJsonPath('data.version', 2)->json('data');

        $this->actingAs($this->staff)->getJson("/api/v1/annual-plans/{$this->plan->id}/attachments")->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $v2['id']);
        $this->assertSame([2, 1], array_column($this->actingAs($this->head)->getJson("/api/v1/attachments/{$v1['id']}/versions")->assertOk()->json('data'), 'version'));
        // Eski versiyani almashtirib bo‘lmaydi
        $this->actingAs($this->staff)->post("/api/v1/attachments/{$v1['id']}/replace", ['file' => UploadedFile::fake()->create('x.pdf', 5, 'application/pdf')])->assertUnprocessable();

        // Faqat yuklagan shaxs o‘chira oladi
        $this->actingAs($this->head)->deleteJson("/api/v1/attachments/{$v2['id']}")->assertForbidden();
        $this->actingAs($this->staff)->deleteJson("/api/v1/attachments/{$v2['id']}")->assertOk();
        $this->actingAs($this->staff)->getJson("/api/v1/annual-plans/{$this->plan->id}/attachments")->assertJsonPath('data.0.id', $v1['id']);
    }

    public function test_attachments_cannot_be_deleted_after_submission(): void
    {
        $attachment = $this->upload($this->staff)->json('data');
        $this->plan->update(['status' => 'submitted']);

        $this->actingAs($this->staff)->deleteJson("/api/v1/attachments/{$attachment['id']}")->assertForbidden();
        // Yuborilgan talabnomaga ham hujjat qo‘shish mumkin (masalan, rahbar tomonidan)
        $this->upload($this->head)->assertCreated();
    }

    public function test_comments_and_timeline(): void
    {
        Unit::factory()->create();
        $this->actingAs($this->head)->postJson("/api/v1/annual-plans/{$this->plan->id}/comments", ['body' => 'Narxlarni tekshiring'])->assertCreated()
            ->assertJsonPath('data.user.id', $this->head->id);
        $this->actingAs($this->staff)->postJson("/api/v1/annual-plans/{$this->plan->id}/comments", ['body' => ''])->assertUnprocessable();
        $this->actingAs($this->staff)->getJson("/api/v1/annual-plans/{$this->plan->id}/comments")->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->outsider)->getJson("/api/v1/annual-plans/{$this->plan->id}/comments")->assertForbidden();
        $this->actingAs($this->outsider)->postJson("/api/v1/annual-plans/{$this->plan->id}/comments", ['body' => 'x'])->assertForbidden();

        $this->upload($this->staff);
        $timeline = $this->actingAs($this->staff)->getJson("/api/v1/annual-plans/{$this->plan->id}/timeline")->assertOk()->json('data');
        $actions = array_column($timeline, 'action');
        $this->assertSame(['comment.created', 'attachment.uploaded'], $actions);
        $this->assertSame('Hujjat yuklandi', $timeline[1]['action_label']);
        $this->assertSame($this->staff->name, $timeline[1]['causer']['name']);
        $this->actingAs($this->outsider)->getJson("/api/v1/annual-plans/{$this->plan->id}/timeline")->assertForbidden();
    }

    public function test_unknown_document_type_returns_404(): void
    {
        $this->actingAs($this->staff)->getJson('/api/v1/unknown-things/1/attachments')->assertNotFound();
        $this->actingAs($this->staff)->getJson('/api/v1/annual-plans/999999/attachments')->assertNotFound();
    }
}
