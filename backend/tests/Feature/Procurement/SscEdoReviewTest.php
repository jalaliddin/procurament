<?php

namespace Tests\Feature\Procurement;

use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\ProcurementAssignment;
use App\Models\PurchaseRequest;
use App\Services\Procurement\AssignmentLetterService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PurchasingFixtures;
use Tests\TestCase;

/** SSC EDO xatini so‘rovga solishtirib tekshiradi: qabul qiladi yoki bo‘limga qaytaradi. */
class SscEdoReviewTest extends TestCase
{
    use PurchasingFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPurchasing();
        Storage::fake('local');
    }

    /** @return array{0: PurchaseRequest, 1: ProcurementAssignment} */
    private function sent(): array
    {
        $plan = $this->approvedPlan([['10', '1500000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);
        $this->advanceToSsc($request);

        return [$request->fresh(), ProcurementAssignment::query()->where('purchase_request_id', $request->id)->firstOrFail()];
    }

    public function test_accept_requires_letter_confirmation(): void
    {
        [$request, $assignment] = $this->sent();
        $url = "/api/v1/procurement-assignments/{$assignment->id}/accept";

        $this->actingAs($this->sscUser)->postJson($url, ['responsible_id' => $this->sscUser->id])
            ->assertUnprocessable()->assertJsonValidationErrors('letter_verified');
        $this->actingAs($this->sscUser)->postJson($url, ['responsible_id' => $this->sscUser->id, 'letter_verified' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('letter_verified');

        $this->actingAs($this->sscUser)->postJson($url, ['responsible_id' => $this->sscUser->id, 'letter_verified' => true])
            ->assertOk()->assertJsonPath('data.status', 'accepted');

        $log = ActivityLog::query()->where('action', 'procurement_assignment.accepted')->firstOrFail();
        $this->assertTrue($log->properties['letter_verified']);

        // Mas’ulni almashtirishda tasdiq so‘ralmaydi va qabul etilmaydi
        $this->actingAs($this->sscUser)->putJson("/api/v1/procurement-assignments/{$assignment->id}/responsible", [
            'responsible_id' => $this->sscUser->id, 'letter_verified' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('letter_verified');
    }

    public function test_accept_without_edo_files_does_not_require_confirmation(): void
    {
        [, $assignment] = $this->sent();
        // Eski topshiriq: EDO xati ilova qilinmagan (joriy fayl yo‘q)
        Attachment::query()->where('document_type', 'edo_letter')->update(['is_current' => false]);

        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/accept", ['responsible_id' => $this->sscUser->id])
            ->assertOk()->assertJsonPath('data.status', 'accepted');

        $log = ActivityLog::query()->where('action', 'procurement_assignment.accepted')->firstOrFail();
        $this->assertArrayNotHasKey('letter_verified', $log->properties);
    }

    public function test_ssc_returns_request_to_department(): void
    {
        [$request, $assignment] = $this->sent();

        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/return", ['comment' => 'Xat raqami mos emas'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled');

        $this->assertSame('procurement_agreed', $request->fresh()->status->value);
        $timeline = collect($this->actingAs($this->staff)->getJson("/api/v1/purchase-requests/{$request->id}/timeline")->assertOk()->json('data'));
        $this->assertSame('Xat raqami mos emas', $timeline->firstWhere('action', 'purchase_request.return_from_ssc')['comment']);
        $this->assertContains('procurement_assignment.returned', $timeline->pluck('action'));
    }

    public function test_return_requires_comment_and_new_assignment(): void
    {
        [, $assignment] = $this->sent();
        $url = "/api/v1/procurement-assignments/{$assignment->id}/return";

        $this->actingAs($this->sscUser)->postJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('comment');

        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/accept", [
            'responsible_id' => $this->sscUser->id, 'letter_verified' => true,
        ])->assertOk();
        $this->actingAs($this->sscUser)->postJson($url, ['comment' => 'Kech qoldi'])->assertStatus(409);
    }

    public function test_resend_after_return_reopens_same_assignment(): void
    {
        [$request, $assignment] = $this->sent();
        $oldFileId = Attachment::query()->where('document_type', 'edo_letter')->value('id');

        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/return", ['comment' => 'Xat raqami mos emas'])->assertOk();

        $this->sendToSsc($request, overrides: [
            'letter_number' => '01-12/400',
            'files' => [UploadedFile::fake()->create('yangi.pdf', 80, 'application/pdf')],
        ])->assertOk()
            ->assertJsonPath('data.status', 'sent_to_ssc')
            ->assertJsonCount(1, 'data.edo_letter.files');

        $again = ProcurementAssignment::query()->where('purchase_request_id', $request->id)->firstOrFail();
        $this->assertSame($assignment->id, $again->id);
        $this->assertSame($assignment->number, $again->number);
        $this->assertSame('new', $again->status->value);
        $this->assertSame('01-12/400', $again->letter_number);
        $this->assertFalse((bool) Attachment::query()->whereKey($oldFileId)->value('is_current'));

        $this->actingAs($this->sscUser)->getJson("/api/v1/procurement-assignments/{$assignment->id}")
            ->assertOk()->assertJsonPath('data.edo_letter.number', '01-12/400')->assertJsonCount(1, 'data.edo_letter.files');
    }

    public function test_resend_after_return_retires_old_system_letter(): void
    {
        [$request, $assignment] = $this->sent();
        $admin = $this->userWithRole('super_admin', ['organization_id' => $this->org->id]);
        app(AssignmentLetterService::class)->generate($assignment, $admin);
        $this->assertTrue(Attachment::query()->where('document_type', 'assignment_letter')->where('is_current', true)->exists());

        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/return", ['comment' => 'Xat raqami mos emas'])->assertOk();
        $this->sendToSsc($request, overrides: ['files' => [UploadedFile::fake()->create('yangi.pdf', 80, 'application/pdf')]])->assertOk();

        $this->assertFalse(Attachment::query()->where('document_type', 'assignment_letter')->where('is_current', true)->exists());
        $admin = $admin->fresh();
        $this->actingAs($admin)->getJson("/api/v1/procurement-assignments/{$assignment->id}")
            ->assertOk()->assertJsonPath('data.can.regenerate_letter', false);
    }

    public function test_only_ssc_acceptor_can_return(): void
    {
        [$request, $assignment] = $this->sent();

        $this->actingAs($this->head)->postJson("/api/v1/procurement-assignments/{$assignment->id}/return", ['comment' => 'x'])->assertForbidden();
        $this->actingAs($this->staff)->postJson("/api/v1/procurement-assignments/{$assignment->id}/return", ['comment' => 'x'])->assertForbidden();
        $this->act($this->head, $request, 'return_from_ssc', ['comment' => 'x'])->assertForbidden();
        $this->assertSame('sent_to_ssc', $request->fresh()->status->value);
    }

    public function test_assignment_detail_shows_edo_letter_and_legacy_letter_still_works(): void
    {
        [, $assignment] = $this->sent();
        $admin = $this->userWithRole('super_admin', ['organization_id' => $this->org->id]);
        $url = "/api/v1/procurement-assignments/{$assignment->id}";

        $this->actingAs($this->sscUser)->getJson($url)->assertOk()
            ->assertJsonPath('data.edo_letter.number', '01-12/345')
            ->assertJsonCount(1, 'data.edo_letter.files')
            ->assertJsonPath('data.can.return', true)
            ->assertJsonPath('data.can.regenerate_letter', false);

        // Tizim xati bo‘lmagan (EDO) topshiriqda qayta yaratish rad etiladi
        $this->actingAs($admin)->postJson("{$url}/letter/regenerate")
            ->assertUnprocessable()->assertJsonPath('code', 'no_system_letter');
        $this->assertFalse(Attachment::query()->where('document_type', 'assignment_letter')->exists());

        // Eski topshiriq: tizim PDF xati yuklanadi va qayta yaratiladi
        app(AssignmentLetterService::class)->generate($assignment, $admin);
        $this->actingAs($this->sscUser)->get("{$url}/letter")->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($admin)->getJson($url)->assertOk()->assertJsonPath('data.can.regenerate_letter', true);
        $this->actingAs($admin)->postJson("{$url}/letter/regenerate")->assertOk();
    }
}
