<?php

namespace Tests\Feature\EndToEnd;

use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Department;
use App\Models\Organization;
use App\Models\ProcurementAssignment;
use App\Models\ProcurementStage;
use App\Models\StockBalance;
use App\Models\StockReservation;
use App\Models\TelegramAccount;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\StockService;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/**
 * Master prompt §14: to‘liq biznes ssenariy faqat API orqali, har bir qadam tegishli rol nomidan.
 * Talabnoma importi → tasdiq → so‘rov → ombor tekshiruvi/rezerv → limit → kelishuv (qaytarish bilan) →
 * EDO xati bilan SSCga yuborish → ombordan berish → SSC qabul, bosqichlar, hujjat, izoh → timeline,
 * bildirishnomalar (ilova ichida va Telegram) → yakuniy holat, hujjatlar saqlangan.
 */
class ProcurementScenarioTest extends TestCase
{
    private User $staff;

    private User $head;

    private User $procurement;

    private User $management;

    private User $sscSpecialist;

    private User $warehouseManager;

    private User $outsider;

    private Department $dept;

    private Warehouse $warehouse;

    private CatalogItem $monoblock;

    protected function setUp(): void
    {
        parent::setUp();

        $org = Organization::factory()->create(['type' => 'head', 'name' => 'Bosh tashkilot']);
        $ssc = Organization::factory()->create(['type' => 'ssc', 'parent_id' => $org->id, 'name' => 'SSC']);
        $this->dept = Department::factory()->create(['organization_id' => $org->id, 'name' => 'AT bo‘limi']);
        $procurementDept = Department::factory()->create(['organization_id' => $org->id, 'name' => 'Xaridlar bo‘limi']);
        $otherDept = Department::factory()->create(['organization_id' => $org->id, 'name' => 'Xo‘jalik bo‘limi']);

        $this->staff = $this->userWithRole('department_staff', ['organization_id' => $org->id, 'department_id' => $this->dept->id, 'email' => 'at.xodim@example.uz']);
        $this->head = $this->userWithRole('department_head', ['organization_id' => $org->id, 'department_id' => $this->dept->id]);
        $this->procurement = $this->userWithRole('procurement_officer', ['organization_id' => $org->id, 'department_id' => $procurementDept->id]);
        $this->management = $this->userWithRole('management', ['organization_id' => $org->id]);
        $this->sscSpecialist = $this->userWithRole('ssc_specialist', ['organization_id' => $ssc->id]);
        $this->warehouseManager = $this->userWithRole('ssc_warehouse_manager', ['organization_id' => $ssc->id]);
        $this->outsider = $this->userWithRole('department_head', ['organization_id' => $org->id, 'department_id' => $otherDept->id]);

        $unit = Unit::factory()->create(['name' => 'dona', 'short_name' => 'dona', 'code' => 'PCS']);
        $category = Category::factory()->create(['name' => 'Kompyuter texnikasi', 'code' => 'IT']);
        $this->monoblock = CatalogItem::factory()->create(['code' => 'MB-001', 'name' => 'Monoblok 23,8"', 'unit_id' => $unit->id, 'category_id' => $category->id, 'type' => 'goods']);

        // SSC omborida 2 dona monoblok
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $ssc->id, 'name' => 'SSC markaziy ombori', 'manager_id' => $this->warehouseManager->id]);
        app(StockService::class)->initial($this->warehouse, $this->monoblock, '2', '9650000', $this->warehouseManager);
    }

    public function test_full_cycle_from_plan_import_to_completed_procurement(): void
    {
        // Administrator Telegram bildirishnomalarini yoqadi; xodim botga bog‘langan
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]])]);
        $this->actingAs($this->userWithRole('super_admin'))->putJson('/api/v1/settings', ['telegram.enabled' => true])->assertOk();
        TelegramAccount::query()->create(['user_id' => $this->staff->id, 'chat_id' => '900001', 'linked_at' => now(), 'is_active' => true]);

        // 1. Mas’ul xodim tizimga kiradi
        $this->postJson('/api/v1/auth/login', ['email' => 'at.xodim@example.uz', 'password' => 'Secret123'])
            ->assertOk()->assertJsonPath('data.email', 'at.xodim@example.uz');

        // 2. Yillik talabnoma yaratiladi va Excel’dan import qilinadi
        $planId = $this->actingAs($this->staff)->postJson('/api/v1/annual-plans', ['department_id' => $this->dept->id, 'year' => (int) now('Asia/Tashkent')->year])
            ->assertCreated()->json('data.id');
        $batch = $this->actingAs($this->staff)->post('/api/v1/imports', ['type' => 'annual_plan_items', 'target_id' => $planId, 'file' => $this->planFile([
            ['MB-001', null, null, null, null, null, 10, 9800000, 3, 'Yangi xodimlar uchun'],
            [null, 'Kanselyariya to‘plami', 'TMB', null, 'dona', null, 50, 45000, 1, null],
        ])])->assertCreated()->json('data');
        $this->assertSame(2, $batch['valid_rows']);
        $this->actingAs($this->staff)->postJson("/api/v1/imports/{$batch['id']}/confirm")->assertOk();
        $plan = $this->actingAs($this->staff)->getJson("/api/v1/annual-plans/{$planId}")->assertOk()->json('data');
        $this->assertSame('100250000.00', $plan['total_amount']);

        // 3–4. Bo‘lim boshlig‘iga yuboriladi; xodim o‘zi tasdiqlay olmaydi; boshliq tasdiqlaydi
        $this->planAction($this->staff, $planId, 'submit')->assertOk()->assertJsonPath('data.status', 'submitted');
        $this->planAction($this->staff, $planId, 'approve')->assertForbidden();
        $this->planAction($this->head, $planId, 'approve')->assertOk()->assertJsonPath('data.status', 'approved');

        // 5. Monoblok uchun xarid so‘rovi
        $planItemId = collect($this->actingAs($this->staff)->getJson("/api/v1/annual-plans/{$planId}/items")->json('data'))
            ->firstWhere('catalog_item_id', $this->monoblock->id)['id'];
        $request = $this->actingAs($this->staff)->postJson('/api/v1/purchase-requests', [
            'annual_plan_id' => $planId,
            'title' => 'Yangi xodimlar uchun monobloklar',
            'justification' => '5 nafar yangi xodim qabul qilindi',
            'items' => [['annual_plan_item_id' => $planItemId, 'quantity' => '5']],
        ])->assertCreated()->assertJsonPath('data.status', 'draft')->json('data');
        $requestId = $request['id'];
        $itemId = $request['items'][0]['id'];

        // 6. Tizim SSC omboridagi qoldiqni ko‘rsatadi
        $stock = $this->actingAs($this->staff)->postJson("/api/v1/purchase-requests/{$requestId}/items/{$itemId}/stock-check")->assertOk()->json('data');
        $this->assertSame('2.000', $stock['total_available']);
        $this->assertSame('SSC markaziy ombori', $stock['warehouses'][0]['warehouse']);

        // 7. Mavjud 2 dona rezerv qilinadi, yetishmagan 3 dona xaridga o‘tadi
        $this->actingAs($this->staff)->postJson("/api/v1/purchase-requests/{$requestId}/items/{$itemId}/reserve", [
            'warehouse_id' => $this->warehouse->id, 'quantity' => '2', 'match_confirmed' => true,
        ])->assertSuccessful();
        $item = $this->actingAs($this->staff)->getJson("/api/v1/purchase-requests/{$requestId}")->json('data.items.0');
        $this->assertSame('2.000', $item['reserved_quantity']);
        $this->assertSame('3.000', $item['purchase_quantity']);

        // 8. Limit tekshiruvi: 5 dona — limit ichida, 12 dona — limitdan oshadi
        $this->actingAs($this->staff)->postJson('/api/v1/purchase-requests/check-limits', ['annual_plan_id' => $planId, 'items' => [['annual_plan_item_id' => $planItemId, 'quantity' => '5']]])
            ->assertOk()->assertJsonPath('data.exceeds', false);
        $this->actingAs($this->staff)->postJson('/api/v1/purchase-requests/check-limits', ['annual_plan_id' => $planId, 'items' => [['annual_plan_item_id' => $planItemId, 'quantity' => '12']]])
            ->assertOk()->assertJsonPath('data.exceeds', true);

        // 9. Kelishuv: boshliq → xaridlar bo‘limi qaytaradi (izoh bilan) → qayta yuboriladi → kelishiladi
        $this->act($this->staff, $requestId, 'submit')->assertOk()->assertJsonPath('data.status', 'submitted_to_head');
        $this->actingAs($this->outsider)->getJson("/api/v1/purchase-requests/{$requestId}")->assertForbidden();
        $this->act($this->head, $requestId, 'approve')->assertOk()->assertJsonPath('data.status', 'procurement_review');
        $this->act($this->procurement, $requestId, 'return')->assertUnprocessable();
        $this->act($this->procurement, $requestId, 'return', ['comment' => 'Texnik tavsifga ekran o‘lchamini qo‘shing'])
            ->assertOk()->assertJsonPath('data.status', 'returned');
        $this->act($this->staff, $requestId, 'submit')->assertOk();
        $this->act($this->head, $requestId, 'approve')->assertOk();
        $this->act($this->procurement, $requestId, 'approve')->assertOk()->assertJsonPath('data.status', 'procurement_agreed');

        // 10–11. Bo‘lim boshlig‘i EDO xati (xat + ilova) bilan SSCga yuboradi → SSC topshirig‘i; ikkinchi urinish qabul qilinmaydi
        $send = fn () => $this->actingAs($this->head)->post("/api/v1/purchase-requests/{$requestId}/send-to-ssc", [
            'files' => [
                UploadedFile::fake()->create('edo-xat.pdf', 80, 'application/pdf'),
                UploadedFile::fake()->create('ilova.docx', 30, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
            ],
            'letter_number' => '01-12/777',
            'letter_date' => now('Asia/Tashkent')->toDateString(),
        ], ['Accept' => 'application/json']);
        $edoFileId = $send()->assertOk()->assertJsonPath('data.status', 'sent_to_ssc')->assertJsonCount(2, 'data.edo_letter.files')
            ->json('data.edo_letter.files.0.id');
        $send()->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
        $assignment = ProcurementAssignment::query()->where('purchase_request_id', $requestId)->firstOrFail();
        $this->assertSame('29400000.00', (string) $assignment->total_amount, 'Topshiriq faqat xarid qilinadigan qism uchun');
        $this->assertSame('01-12/777', $assignment->letter_number);
        $this->actingAs($this->sscSpecialist)->get("/api/v1/attachments/{$edoFileId}/download")->assertOk();
        $this->actingAs($this->sscSpecialist)->get("/api/v1/procurement-assignments/{$assignment->id}/letter")->assertNotFound();

        // Ombor mudiri rezervdagi 2 donani bo‘limga beradi
        $reservation = StockReservation::query()->where('purchase_request_item_id', $itemId)->firstOrFail();
        $this->actingAs($this->staff)->postJson("/api/v1/stock-reservations/{$reservation->id}/issue")->assertForbidden();
        $this->actingAs($this->warehouseManager)->postJson("/api/v1/stock-reservations/{$reservation->id}/issue", ['comment' => 'Bo‘limga berildi'])->assertOk();
        $balance = StockBalance::query()->where('warehouse_id', $this->warehouse->id)->where('catalog_item_id', $this->monoblock->id)->firstOrFail();
        $this->assertSame(['0.000', '0.000'], [(string) $balance->quantity, (string) $balance->reserved_quantity]);

        // 12. SSC qabul qiladi va mas’ul biriktiradi
        $this->actingAs($this->sscSpecialist)->postJson("/api/v1/procurement-assignments/{$assignment->id}/accept", ['letter_verified' => true, 'responsible_id' => $this->sscSpecialist->id])
            ->assertOk()->assertJsonPath('data.status', 'accepted');
        $this->actingAs($this->staff)->getJson("/api/v1/purchase-requests/{$requestId}")->assertJsonPath('data.status', 'accepted_by_ssc');
        // Ro‘yxat (topshirig‘i bor so‘rov bilan) — topshiriq raqami va xat sanasi ko‘rinadi
        $this->actingAs($this->staff)->getJson('/api/v1/purchase-requests')->assertOk()
            ->assertJsonPath('data.0.assignment.number', $assignment->number)
            ->assertJsonPath('data.0.assignment.letter_date', $assignment->letter_date->toDateString());

        // 13. Bosqichlar, muddat, hujjat va izoh
        $stages = ProcurementStage::query()->where('procurement_assignment_id', $assignment->id)->orderBy('sort_order')->get();
        $this->assertCount(12, $stages);
        $this->stage($stages[0], ['status' => 'completed', 'comment' => 'Topshiriq ro‘yxatga olindi'])->assertOk();
        $this->actingAs($this->staff)->getJson("/api/v1/purchase-requests/{$requestId}")->assertJsonPath('data.status', 'in_procurement');
        $newDeadline = now('Asia/Tashkent')->addDays(20)->toDateString();
        $this->stage($stages[1], ['status' => 'in_progress', 'planned_end_date' => $newDeadline])->assertOk();
        $offerId = $this->actingAs($this->sscSpecialist)->post("/api/v1/procurement-stages/{$stages[4]->id}/attachments", [
            'file' => UploadedFile::fake()->create('tijorat-taklifi.pdf', 40, 'application/pdf'),
            'document_type' => 'commercial_offer',
        ])->assertCreated()->json('data.id');
        $this->actingAs($this->staff)->postJson("/api/v1/purchase-requests/{$requestId}/comments", ['body' => 'Yetkazib berish muddati qachon?'])->assertCreated();
        $this->actingAs($this->sscSpecialist)->postJson("/api/v1/purchase-requests/{$requestId}/comments", ['body' => 'Shartnoma imzolangach 14 kun ichida.'])->assertCreated();

        // 14. Timeline: bo‘lim va rahbariyat butun tarixni ko‘radi, begona bo‘lim — yo‘q
        $actions = collect($this->actingAs($this->staff)->getJson("/api/v1/purchase-requests/{$requestId}/timeline")->assertOk()->json('data'))->pluck('action');
        foreach (['purchase_request.created', 'purchase_request.reserved', 'purchase_request.submit', 'purchase_request.return',
            'purchase_request.approve', 'purchase_request.send_to_ssc',
            'procurement_assignment.created', 'procurement_assignment.accepted', 'attachment.uploaded', 'comment.created'] as $action) {
            $this->assertContains($action, $actions, "Timeline’da yo‘q: {$action}");
        }
        $this->actingAs($this->management)->getJson("/api/v1/purchase-requests/{$requestId}/timeline")->assertOk();
        $this->actingAs($this->outsider)->getJson("/api/v1/purchase-requests/{$requestId}/timeline")->assertForbidden();

        // 15. Bildirishnomalar: ilova ichida (qaytarish izohi bilan) va Telegram
        $events = collect($this->actingAs($this->staff)->getJson('/api/v1/notifications?per_page=50')->assertOk()->json('data'));
        $returned = $events->firstWhere('event', 'request.returned');
        $this->assertNotNull($returned);
        $this->assertSame('Texnik tavsifga ekran o‘lchamini qo‘shing', $returned['comment']);
        $this->assertTrue($events->pluck('event')->contains('stage.changed'));
        $this->assertNotNull(collect($this->actingAs($this->head)->getJson('/api/v1/notifications')->json('data'))->firstWhere('event', 'request.submitted'));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/sendMessage') && $r['chat_id'] === '900001'
            && str_contains($r['text'], $request['number']));

        // 16. Barcha bosqichlar yakunlanadi → xarid yakunlandi, hujjatlar saqlanib qoladi
        foreach ($stages->slice(1) as $stage) {
            $this->stage($stage, ['status' => 'completed'])->assertOk();
        }
        $this->actingAs($this->sscSpecialist)->postJson("/api/v1/procurement-assignments/{$assignment->id}/complete", ['comment' => 'Tovar qabul qilindi'])
            ->assertOk()->assertJsonPath('data.status', 'completed');
        $this->actingAs($this->staff)->getJson("/api/v1/purchase-requests/{$requestId}")->assertOk()->assertJsonPath('data.status', 'completed');

        $this->actingAs($this->staff)->get("/api/v1/attachments/{$edoFileId}/download")->assertOk();
        $this->actingAs($this->staff)->get("/api/v1/attachments/{$offerId}/download")->assertOk();
        $this->actingAs($this->outsider)->get("/api/v1/attachments/{$offerId}/download")->assertForbidden();
        $this->assertNotNull(collect($this->actingAs($this->staff)->getJson('/api/v1/notifications?per_page=50')->json('data'))->firstWhere('event', 'request.completed'));
    }

    private function planAction(User $user, int $planId, string $action, array $body = [])
    {
        return $this->actingAs($user)->postJson("/api/v1/annual-plans/{$planId}/transitions/{$action}", $body);
    }

    private function act(User $user, int $requestId, string $action, array $body = [])
    {
        return $this->actingAs($user)->postJson("/api/v1/purchase-requests/{$requestId}/transitions/{$action}", $body);
    }

    private function stage(ProcurementStage $stage, array $data)
    {
        return $this->actingAs($this->sscSpecialist)->putJson("/api/v1/procurement-stages/{$stage->id}", $data);
    }

    private function planFile(array $rows): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray(array_merge(
            [['Katalog kodi', 'Nomi', 'Turi', 'Kategoriya kodi', 'O‘lchov birligi', 'Texnik xususiyatlar', 'Miqdor', 'Narx', 'Kutilayotgan oy', 'Asoslash']],
            $rows,
        ), null, 'A1', true);
        $path = tempnam(sys_get_temp_dir(), 'plan').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return new UploadedFile($path, 'talabnoma.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
    }
}
