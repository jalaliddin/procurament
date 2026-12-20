# EDO xati bilan SSCga to‘g‘ridan-to‘g‘ri yuborish va o‘xshash TMBlar — bajarish rejasi

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Rahbar bosqichini olib tashlash. Xaridlar bo‘limi kelishgach, bo‘lim boshlig‘i EDO xati fayllarini (1–10 ta) ilova qilib so‘rovni SSCga o‘zi yuboradi. SSC xatni tekshirib qabul qiladi yoki qaytaradi. Ombor tekshiruvida o‘xshash TMBlar taklif qilinadi va ularni rezerv qilish mumkin bo‘ladi.

**Architecture:** Status o‘zgarishlari avvalgidek `WorkflowService` orqali o‘tadi: `procurement_agreed --send_to_ssc--> sent_to_ssc` va `sent_to_ssc --return_from_ssc--> procurement_agreed`. EDO fayllari so‘rovga `edo_letter` turidagi tizim hujjati sifatida ilova qilinadi, xat raqami va sanasi `procurement_assignments.letter_number/letter_date` ga yoziladi. O‘xshash TMBlar `SimilarStockFinder` orqali topiladi: matn normallashtiriladi va tokenlar mosligi bo‘yicha PHP’da ball hisoblanadi.

**Tech Stack:** Laravel 13 / PHP 8.4 / MySQL 8.4 (PHPUnit), React + TS + Mantine + TanStack Query (Vitest).

**Spec:** `docs/superpowers/specs/2026-12-20-edo-letter-direct-ssc-design.md`

## Global Constraints

- Har bir status o‘zgarishi faqat `WorkflowService::transition()` yoki `systemTransition()` orqali bo‘ladi (qulf, audit, bildirishnoma shu yerda).
- Kodda faqat permission nomi tekshiriladi, rol nomi tekshirilmaydi.
- Nomlar: permission — `purchase_requests.send_to_ssc`, hujjat turi — `edo_letter`, amallar — `send_to_ssc` va `return_from_ssc`.
- EDO fayllari: kamida 1 ta, ko‘pi bilan 10 ta. Har bir fayl `config('procurement.attachments.mimes')` turlaridan biri va `config('procurement.attachments.max_kb')` dan katta emas. **Jami hajm ≤ 25 MB (25600 KB)**, chunki nginx `client_max_body_size 26m` va PHP `post_max_size 26M`.
- `letter_number` — majburiy satr, ko‘pi bilan 100 belgi. `letter_date` — majburiy, `Y-m-d` formatida, bugungi kundan (Asia/Tashkent) keyin bo‘lmaydi.
- Matnlar o‘zbek lotinida. Apostrof — `‘` (U+2018), loyihadagidek. Backend xabarlari `__()` bilan, frontend matnlari `t()` bilan yoziladi.
- Miqdor va pul hisob-kitobi faqat `App\Support\Money` orqali.
- Migratsiyalar production’da xavfsiz bo‘lishi kerak: destruktiv buyruq yo‘q, tarix (approvals, activity_logs, eski xatlar) o‘chirilmaydi. `management_review`/`management_approved` status kodlari va enum case’lari tarix uchun qoladi.
- Buyruqlar: backend testlari — `make test-backend args="--filter <Nom>"`, to‘liq suite — `make test-backend`, lint — `make lint`. Frontend — `cd frontend && npm test && npm run lint && npm run typecheck`.
- **Ish alohida git worktree’da bajariladi** (`superpowers:using-git-worktrees`): shu repoda boshqa sessiya parallel ishlayapti (commit qilinmagan import o‘zgarishlari, «dark sidebar / dashboard» rejasi). Commit faqat shu task fayllari bilan: `git add -- <yo‘llar>`; `git add backend`, `git add frontend`, `git add .` ishlatilmaydi. `DashboardPage.tsx` va `navigation.ts` o‘sha rejada ham o‘zgaradi — merge’da ziddiyat bo‘lishi mumkin.
- Commit xabari oxirida: `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`.

## Review Focus

1. **Jami 25 MB dan katta EDO fayllari.** Bunday so‘rov Laravel’ga yetib bormasdan nginx 413 qaytaradi. Shuning uchun frontend yuborishdan oldin jami hajmni tekshirib aniq xabar ko‘rsatishi, server ham jami hajmni validatsiya qilishi kerak (Task 1 va Task 6 testlari).
2. **SSC qaytargandan keyin qayta yuborish va ikki marta bosish.** Qayta yuborilganda xuddi o‘sha topshiriq (o‘sha TX raqami bilan) qayta ochiladi va faqat yangi fayllar to‘plami ko‘rinadi. Ikkinchi yuborish urinishi 422 `invalid_transition` qaytaradi, `UNIQUE(purchase_request_id)` buzilmaydi (Task 1 va Task 2).
3. **Kirill/lotin harflari va katta-kichik harf aralash nomlar.** «НР 1010» va «HP 1010», «АВТОМАТ» va «Автомат» bir xil topilishi kerak (Task 4 unit testlari).
4. **Boshqa o‘lchov birligidagi o‘xshash TMBni rezerv qilish** rad etiladi (`unit_mismatch`, Task 5).
5. **Eski ma’lumot.** `management_review` holatidagi so‘rovlar ko‘chiriladi. Tizim PDF xati bor eski topshiriqlarda xat yuklab olinadi va qayta yaratiladi. Eski timeline amallari nomlari bilan ko‘rinadi (Task 1 migratsiya testi, Task 2 legacy xat testi).

---

### Task 1: Rahbar bosqichi o‘rniga «EDO xati bilan SSCga yuborish» (backend)

**Files:**
- Create: `backend/database/migrations/2026_12_20_000200_replace_management_step_with_edo_letter.php`
- Create: `backend/app/Services/Purchasing/EdoLetterService.php`
- Create: `backend/app/Http/Requests/PurchaseRequest/SendToSscRequest.php`
- Modify: `backend/app/Support/Permissions.php`, `backend/database/seeders/SystemSeeder.php`, `backend/app/Enums/PurchaseRequestStatus.php`, `backend/config/procurement.php`
- Modify: `backend/app/Services/Purchasing/PurchaseRequestWorkflow.php`, `backend/app/Services/Procurement/AssignmentService.php`
- Modify: `backend/app/Http/Controllers/Api/V1/PurchaseRequestController.php`, `backend/app/Http/Controllers/Api/V1/AttachmentController.php`, `backend/routes/api.php`
- Modify: `backend/app/Policies/PurchaseRequestPolicy.php`, `backend/lang/uz/activity.php`
- Modify: `backend/database/seeders/DemoDataSeeder.php`
- Modify (eski zanjirdan helper’ga o‘tkazish): `backend/tests/Concerns/PurchasingFixtures.php`, `tests/Feature/PurchaseRequest/ApprovalWorkflowTest.php`, `tests/Feature/Notifications/NotificationsTest.php`, `tests/Feature/Reports/DashboardTest.php`, `tests/Feature/Reports/ReportsTest.php`, `tests/Feature/Procurement/ProcurementTrackingTest.php`, `tests/Feature/EndToEnd/ProcurementScenarioTest.php`, `tests/Feature/Seed/DemoSeedTest.php`
- Test: `backend/tests/Feature/PurchaseRequest/SendToSscTest.php`

**Interfaces:**
- Produces:
  - Endpoint `POST /api/v1/purchase-requests/{purchase_request}/send-to-ssc` (multipart): `files[]`, `letter_number`, `letter_date`, `comment?`, `expected_status?`. Javobi — so‘rov detali (`PurchaseRequestController::detail`).
  - `EdoLetterService::store(PurchaseRequest $request, array $files, User $user): Collection<Attachment>`. Avval shu so‘rovning joriy `edo_letter` fayllarini `is_current=false` qiladi, keyin har bir faylni `AttachmentService::store($request, $file, 'edo_letter', null, $user)` bilan saqlaydi.
  - `EdoLetterService::current(PurchaseRequest $request): Collection<Attachment>` — joriy `edo_letter` fayllari, `id` bo‘yicha tartiblangan.
  - `EdoLetterService::payload(PurchaseRequest $request, ?ProcurementAssignment $assignment): ?array`. Qaytaradi: `['number' => string, 'date' => 'Y-m-d', 'files' => [['id', 'title', 'original_name', 'size', 'download_url' => '/attachments/{id}/download']]]`. Joriy fayl bo‘lmasa — `null`.
  - `AssignmentService::openForRequest(PurchaseRequest $request, User $user, string $letterNumber, string $letterDate): ProcurementAssignment`. Bu `createForRequest` ning o‘rnini bosadi. Topshiriq yo‘q bo‘lsa — yaratadi (TX raqami, muddat va SSC qoidalari avvalgidek, `letter_number`/`letter_date` — EDO xatiniki). `Cancelled` holatidagi topshiriq bo‘lsa — `New` ga qaytarib, xat maydonlari, `due_date`, `ssc_organization_id`, `total_amount` ni yangilaydi va `procurement_assignment.reopened` ni loglaydi. Boshqa holatda — `BusinessRuleException` (`assignment_exists`).
  - So‘rov detali JSON’ida `edo_letter` maydoni (payload yoki `null`) paydo bo‘ladi.
  - Test helper’lari (`PurchasingFixtures`): `sendToSsc(PurchaseRequest $r, ?User $by = null, array $overrides = [])` va `advanceToSsc(PurchaseRequest $r): void` (pastda).

- [ ] **Step 1: Test helper’larini qo‘shish** (`tests/Concerns/PurchasingFixtures.php`)

```php
protected function sendToSsc(PurchaseRequest $request, ?User $by = null, array $overrides = [])
{
    return $this->actingAs($by ?? $this->head)->post("/api/v1/purchase-requests/{$request->id}/send-to-ssc", $overrides + [
        'files' => [UploadedFile::fake()->create('edo-xat.pdf', 120, 'application/pdf')],
        'letter_number' => '01-12/345',
        'letter_date' => now('Asia/Tashkent')->toDateString(),
    ], ['Accept' => 'application/json']);
}

protected function advanceToSsc(PurchaseRequest $request): void
{
    $this->act($this->staff, $request, 'submit')->assertOk();
    $this->act($this->head, $request, 'approve')->assertOk();
    $this->act($this->procurement, $request, 'approve')->assertOk();
    $this->sendToSsc($request)->assertOk();
}
```

- [ ] **Step 2: Muvaffaqiyatsiz testlarni yozish** (`tests/Feature/PurchaseRequest/SendToSscTest.php`, `setUp` ichida `Storage::fake('local')`)

```php
public function test_head_sends_agreed_request_with_edo_files_to_ssc(): void
{   // agreed holatigacha olib boriladi (submit, head approve, procurement approve)
    $r = $this->sendToSsc($request, overrides: ['files' => [UploadedFile::fake()->create('xat.pdf', 100, 'application/pdf'), UploadedFile::fake()->create('ilova.xlsx', 50, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')]]);
    $r->assertOk()->assertJsonPath('data.status', 'sent_to_ssc')->assertJsonPath('data.assignment.status', 'new')
      ->assertJsonPath('data.edo_letter.number', '01-12/345')->assertJsonCount(2, 'data.edo_letter.files')
      ->assertJsonCount(2, 'data.approvals');                       // department_head, procurement — rahbar yo‘q
    $a = ProcurementAssignment::where('purchase_request_id', $request->id)->firstOrFail();
    $this->assertMatchesRegularExpression('/^TX-\d{4}-\d{5}$/', $a->number);
    $this->assertSame('01-12/345', $a->letter_number);
    $this->assertFalse(Attachment::where('document_type', 'assignment_letter')->exists());
    $fileId = $r->json('data.edo_letter.files.0.id');
    $this->actingAs($this->sscUser)->get("/api/v1/attachments/{$fileId}/download")->assertOk();
    $this->actingAs($this->otherHead)->get("/api/v1/attachments/{$fileId}/download")->assertForbidden();
    // timeline: purchase_request.send_to_ssc, procurement_assignment.created, attachment.uploaded (2 marta)
}

public function test_send_validates_files_number_and_date(): void
{   // har biri alohida yuborish → 422 va xato maydoni; status procurement_agreed bo‘lib qoladi
    // files yo‘q → errors.files; letter_number '' → errors.letter_number; letter_date ertaga → errors.letter_date
    // 11 ta fayl → errors.files; 3 × 9000 KB (jami > 25600 KB) → errors.files
    $this->act($this->head, $request, 'send_to_ssc')->assertUnprocessable()->assertJsonPath('code', 'edo_letter_required');
}

public function test_only_own_department_head_can_send(): void
{   // $this->procurement, $this->otherHead, $this->staff → 403
}

public function test_management_step_is_removed(): void
{
    $this->act($this->procurement, $request, 'send_to_management')->assertUnprocessable()->assertJsonPath('code', 'invalid_transition');
    $this->assertFalse(WorkflowTransition::where('entity', 'purchase_request')
        ->where(fn ($q) => $q->where('action', 'send_to_management')->orWhereIn('from_status', ['management_review', 'management_approved']))->exists());
    $this->assertFalse(Permission::where('name', 'purchase_requests.approve_management')->exists());
}

public function test_edo_files_cannot_be_uploaded_or_deleted_manually(): void
{   // POST /attachments (document_type=edo_letter) → 422; yuborilgan EDO faylini DELETE qilish → 403
}

public function test_migration_moves_requests_waiting_for_management(): void
{   // so‘rovni DB orqali status=management_review qilish; eski permission va o‘tishlarni qayta qo‘shish;
    // (require database_path('migrations/2026_12_20_000200_replace_management_step_with_edo_letter.php'))->up();
    // tekshirish: status procurement_agreed; activity_logs da 'purchase_request.management_step_removed'
    // (old_status=management_review, properties.system=true); eski o‘tishlar yo‘q;
    // department_head roli hasPermissionTo('purchase_requests.send_to_ssc')
}
```

- [ ] **Step 3: Testlar yiqilishini ko‘rish**

Run: `make test-backend args="--filter SendToSscTest"`
Expected: FAIL — route `send-to-ssc` yo‘q (404) yoki sinflar mavjud emas.

- [ ] **Step 4: Konfiguratsiya, ruxsat va o‘tishlar**
  - `Permissions::all()` ga `'purchase_requests.send_to_ssc' => 'So‘rovni EDO xati bilan SSCga yuborish'` qo‘shiladi, `approve_management` olib tashlanadi. `defaultRoles()`: `department_head` ga `send_to_ssc` beriladi. `management` rolidan `approve_management` olinadi, tavsifi — `'Monitoring va hisobotlar'`.
  - `SystemSeeder::transitions()`: `send_to_management`, `management_review` va `management_approved` dagi barcha qatorlar olib tashlanadi, `cancel` siklidan ham shu ikki status chiqariladi. Qo‘shiladigan qatorlar: `[$pr, 'procurement_agreed', 'send_to_ssc', 'sent_to_ssc', 'purchase_requests.send_to_ssc', false, 'EDO xati bilan SSCga yuborish']` va `[$pr, 'sent_to_ssc', 'return_from_ssc', 'procurement_agreed', 'procurement.accept', true, 'SSC qaytardi']`.
  - `PurchaseRequestStatus::defaults()`: `procurement_agreed` nomi — `'Xaridlar kelishgan — EDO xati kutilmoqda'`. Ikki `management_*` case’iga «faqat tarix uchun» izohi yoziladi.
  - `config/procurement.php`: `document_types` ga `'edo_letter' => 'EDO (ijro) xati va ilovalari'` qo‘shiladi, `system_types` — `['assignment_letter', 'edo_letter']`.
  - Migratsiya `up()` (eski o‘rnatishlarda seeder `firstOrCreate` ishlatgani uchun shu yerda ham qilinadi):
    1. `send_to_ssc` permission’i yaratiladi (label, group) va mavjud `department_head` hamda `super_admin` rollariga beriladi;
    2. `approve_management` permission’i o‘chiriladi;
    3. eski o‘tishlar o‘chirilib, ikki yangisi qo‘shiladi (mavjud bo‘lmasa);
    4. `procurement_agreed` nomi faqat eski standart nomga teng bo‘lsa yangilanadi;
    5. `management_review` → `procurement_agreed`; `management_approved` → topshirig‘i bo‘lsa `sent_to_ssc`, bo‘lmasa `procurement_agreed`. Har biri uchun `ActivityLogger::log('purchase_request.management_step_removed', $pr, ['context' => $pr, 'old_status' => …, 'new_status' => …, 'properties' => ['system' => true]])` yoziladi;
    6. `notification_preferences` dan `event = 'request.awaiting_management'` qatorlari o‘chiriladi;
    7. oxirida spatie keshi tozalanadi.
  - `down()` hech narsa qilmaydi, sababi izohda: ma’lumot ko‘chirilgani uchun orqaga qaytarilmaydi.

- [ ] **Step 5: Workflow va servislar**
  - `PurchaseRequestWorkflow`:
    - `SYSTEM_ACTIONS = ['accept', 'start', 'complete', 'return_from_ssc']`;
    - `STAGES` dan `management_review` olib tashlanadi;
    - `authorize`: `procurement_agreed` holatida `send_to_ssc` amali uchun `canAccessDepartment`, shu holatdagi boshqa amallar uchun — avvalgidek tashkilot doirasi;
    - `validate`: `send_to_ssc` uchun `$input['edo_files']` bo‘sh bo‘lmagan `UploadedFile[]` bo‘lishi kerak, aks holda `BusinessRuleException('…EDO xati fayllarini ilova qiling…', [], 'edo_letter_required')`;
    - `apply`: `send_to_ssc` da avval `openForRequest(...)`, keyin `EdoLetterService::store(...)` chaqiriladi. Eski `approve → management_approved` tarmog‘i olib tashlanadi;
    - `followUp()` doim `null` qaytaradi.
  - `AssignmentService`: `createForRequest` → `openForRequest` (Interfaces’dagi qoidalar bilan). `issueLetter()` o‘chiriladi. `AssignmentLetterService` eski xatlar uchun qoladi.
  - `SendToSscRequest`:
    - `files` → `['required', 'array', 'min:1', 'max:10', <jami hajm ≤ 25600 KB tekshiruvchi closure>]`;
    - `files.*` → `AttachmentUploadRequest` dagi `file` qoidalari bilan bir xil;
    - `letter_number` → `['required', 'string', 'max:100']`;
    - `letter_date` → `['required', 'date_format:Y-m-d', 'before_or_equal:'.today('Asia/Tashkent')]`;
    - `comment` → `['nullable', 'string', 'max:2000']`, `expected_status` → `['nullable', 'string']`.
    - Xabarlar o‘zbekcha, jami hajm uchun: `'EDO fayllarining jami hajmi 25 MB dan oshmasligi kerak.'`.
  - `PurchaseRequestController::sendToSsc(SendToSscRequest $request, PurchaseRequest $purchaseRequest)`:
    - avval `authorize('view')`;
    - keyin `workflow->transition($pr, 'send_to_ssc', $user, ['comment', 'expected_status', 'edo_files' => $request->file('files'), 'letter_number', 'letter_date'])`;
    - javob — `detail()`. `detail()` ga `'edo_letter' => $this->edoLetters->payload($pr, $pr->assignment)` qo‘shiladi.
  - Route `routes/api.php` da `transitions` qatoridan keyin qo‘shiladi.
  - `AttachmentController::destroy`: tizim turidagi hujjat uchun `abort_if(in_array($attachment->document_type, config('procurement.attachments.system_types'), true), 403, …)`.
  - `PurchaseRequestPolicy::APPROVER_PERMISSIONS` da `approve_management` o‘rniga `send_to_ssc` yoziladi.
  - `lang/uz/activity.php` ga quyidagilar qo‘shiladi: `purchase_request.send_to_ssc` → `'EDO xati bilan SSCga yuborildi'`, `purchase_request.return_from_ssc` → `'SSC qaytardi'`, `purchase_request.management_step_removed` → `'Rahbar bosqichi olib tashlandi (tizim)'`, `procurement_assignment.reopened` → `'Topshiriq qayta yuborildi'`, `procurement_assignment.returned` → `'SSC topshiriqni qaytardi'`. `send_to_management` yorlig‘i tarix uchun qoladi.

- [ ] **Step 6: Yangi testlarni o‘tkazish**

Run: `make test-backend args="--filter SendToSscTest"`
Expected: PASS (6 test).

- [ ] **Step 7: Eski zanjirga tayangan chaqiruvchilarni yangilash**
  - Testlar: `send_to_management` va `management` + `approve` qadamlari `sendToSsc()` yoki `advanceToSsc()` bilan almashtiriladi. Rahbar tasdig‘i va avtomatik tizim PDF’iga tegishli tasdiqlar olib tashlanadi (yangi oqim `SendToSscTest` da tekshiriladi). `NotificationsTest` dagi `request.awaiting_management` tasdig‘i ham olib tashlanadi — uning o‘rnini Task 3 qo‘shadi. Tizim xati kerak bo‘lgan topshiriq testlarida setup `app(AssignmentLetterService::class)->generate($assignment, $user)` bilan qilinadi. `ProcurementScenarioTest` da ikkinchi yuborish urinishi 422 qaytarishi tekshiriladi, timeline ro‘yxatidan `send_to_management` chiqariladi.
  - `DemoDataSeeder::flow()`:
    - `send_to_management` va rahbar `approve` juftligi bitta `send_to_ssc` qadamiga almashtiriladi. Uni shu so‘rovni 2-qadamda tasdiqlagan bo‘lim boshlig‘i bajaradi.
    - `send_to_ssc` uchun input: `edo_files` — vaqtinchalik faylga yozilgan kichik PDF dan `new UploadedFile($tmp, 'EDO-xat.pdf', 'application/pdf', null, true)`; `letter_number` — `'01-12/'.$n`; `letter_date` — shu qadam sanasi.
    - `management_review` da to‘xtagan demo so‘rov endi `procurement_agreed` da to‘xtaydi.
  - `DemoSeedTest` dagi status sonlari shunga moslanadi.

- [ ] **Step 8: To‘liq backend suite**

Run: `make test-backend`
Expected: PASS, birorta test yiqilmagan.

- [ ] **Step 9: Commit**

```bash
git add -- <shu task «Files» ro‘yxatidagi yo‘llar>
git commit -m "Replace management approval with EDO letter sent directly to SSC"
```

---

### Task 2: SSC — EDO xatini tekshirib qabul qilish yoki qaytarish (backend)

**Files:**
- Create: `backend/app/Http/Requests/Procurement/ReturnAssignmentRequest.php`
- Modify: `backend/app/Services/Procurement/AssignmentService.php`, `backend/app/Http/Controllers/Api/V1/ProcurementAssignmentController.php`, `backend/app/Http/Requests/Procurement/AcceptAssignmentRequest.php`, `backend/routes/api.php`
- Test: `backend/tests/Feature/Procurement/SscEdoReviewTest.php`

**Interfaces:**
- Consumes: `EdoLetterService::payload()`, `openForRequest()`, `return_from_ssc` o‘tishi, `advanceToSsc()` va `sendToSsc()` (Task 1).
- Produces:
  - `POST /api/v1/procurement-assignments/{id}/accept` endi `letter_verified` ni talab qiladi (`accepted`, faqat accept route’ida; `responsible` route’ida — `prohibited`).
  - `POST /api/v1/procurement-assignments/{id}/return` — `{comment}` (majburiy, ko‘pi bilan 2000 belgi).
  - `AssignmentService::returnToDepartment(ProcurementAssignment $a, string $comment, User $user): ProcurementAssignment`.
  - Topshiriq detali JSON’ida `edo_letter` (payload yoki `null`) va `can.return` paydo bo‘ladi. `can.regenerate_letter` faqat tizim xati mavjud bo‘lsa `true`.

- [ ] **Step 1: Muvaffaqiyatsiz testlarni yozish**

```php
public function test_accept_requires_letter_confirmation(): void
{   // advanceToSsc; accept {responsible_id} → 422 errors.letter_verified
    // accept {responsible_id, letter_verified: true} → 200, data.status 'accepted'
    // activity 'procurement_assignment.accepted' properties.letter_verified === true
}

public function test_ssc_returns_request_to_department(): void
{   // POST return {comment: 'Xat raqami mos emas'} → 200, data.status 'cancelled'
    $this->assertSame('procurement_agreed', $request->fresh()->status->value);
    // so‘rov timeline: 'purchase_request.return_from_ssc' (comment 'Xat raqami mos emas'), 'procurement_assignment.returned'
}

public function test_return_requires_comment_and_new_assignment(): void
{   // comment yo‘q → 422 errors.comment; qabul qilingandan keyin return → 409
}

public function test_resend_after_return_reopens_same_assignment(): void
{   // return → sendToSsc(letter_number '01-12/400', 1 ta yangi fayl) → 200
    // topshiriq id va number o‘zgarmagan; status 'new'; letter_number '01-12/400'
    // data.edo_letter.files soni 1; eski fayl bazada is_current=false bo‘lib qolgan
}

public function test_only_ssc_acceptor_can_return(): void
{   // $this->head va $this->staff → POST return 403; act($head, $request, 'return_from_ssc') → 403
}

public function test_assignment_detail_shows_edo_letter_and_legacy_letter_still_works(): void
{   // GET topshiriq → data.edo_letter.number '01-12/345', can.return true, can.regenerate_letter false
    // AssignmentLetterService::generate($a, $admin) dan keyin: GET /letter → 200 application/pdf, can.regenerate_letter true
}
```

- [ ] **Step 2: Testlar yiqilishini ko‘rish**

Run: `make test-backend args="--filter SscEdoReviewTest"`
Expected: FAIL — `letter_verified` talab qilinmaydi, `return` route’i yo‘q.

- [ ] **Step 3: Amalga oshirish**
  - `AcceptAssignmentRequest`: `'letter_verified' => $this->is('api/v1/procurement-assignments/*/accept') ? ['accepted'] : ['prohibited']`, xabari — `'EDO xati so‘rovga mos kelishini tasdiqlang.'`. `accept()` logiga `'letter_verified' => true` property’si qo‘shiladi.
  - `returnToDepartment`:
    - `lock()` bilan qulflanadi;
    - topshiriq statusi `New` bo‘lmasa — `ConflictException`;
    - status → `Cancelled`, `procurement_assignment.returned` logi (comment bilan) yoziladi;
    - so‘ng `workflow->systemTransition($request, 'return_from_ssc', $user, ['comment' => $comment])`.
  - Controller’da `returnToDepartment(ReturnAssignmentRequest $request, ProcurementAssignment $a)` metodi: `authorize('accept', $a)`, javob — `detail()`. `detail()` ga `edo_letter` va `'return' => status === New && gate accept` qo‘shiladi, `regenerate_letter` ga `&& $letter !== null` sharti qo‘shiladi.
  - Route `.../{procurement_assignment}/return` qo‘shiladi.

- [ ] **Step 4: Testlarni o‘tkazish va to‘liq suite**

Run: `make test-backend args="--filter SscEdoReviewTest"`, keyin `make test-backend`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add -- <shu task «Files» ro‘yxatidagi yo‘llar>
git commit -m "Let SSC verify the EDO letter on accept and return mismatched requests"
```

---

### Task 3: Bildirishnomalar, kelishuv inbox’i va dashboard (backend)

**Files:**
- Modify: `backend/app/Services/Notifications/ProcurementNotifications.php`, `backend/app/Support/NotificationEvents.php`, `backend/app/Services/Approvals/ApprovalInboxService.php`, `backend/app/Services/Reports/DashboardService.php`
- Test: `backend/tests/Feature/Notifications/NotificationsTest.php`, `backend/tests/Feature/Reports/DashboardTest.php`, `backend/tests/Feature/PurchaseRequest/ApprovalWorkflowTest.php`

**Interfaces:**
- Produces:
  - Yangi hodisalar: `request.awaiting_edo_letter` (label/title: `'So‘rov EDO xatini kutmoqda'` / `'Xarid so‘rovi kelishildi — EDO xatini ilova qilib SSCga yuboring'`), `request.returned_by_ssc` (`'SSC so‘rovni qaytardi'`), `request.sent_to_ssc` (`'So‘rov SSCga yuborildi'`). `request.awaiting_management` va `request.approved` olib tashlanadi.
  - Dashboard KPI kaliti `requests_awaiting_edo_letter` (`procurement_agreed` holatidagi so‘rovlar soni). `requests_awaiting_management` olib tashlanadi.

- [ ] **Step 1: Muvaffaqiyatsiz testlarni yozish**

```php
public function test_procurement_agreement_asks_department_head_for_edo_letter(): void
{   // procurement approve → assertEvents($this->head, ['request.awaiting_edo_letter']); otherHead — hech narsa
}
public function test_ssc_return_notifies_head_and_requester(): void
{   // advanceToSsc → SSC return → head va staff 'request.returned_by_ssc' oladi
}
public function test_send_to_ssc_notifies_requester_and_ssc(): void
{   // sendToSsc → staff 'request.sent_to_ssc', sscUser 'assignment.new'
}
public function test_inbox_shows_agreed_requests_to_department_head_only(): void   // ApprovalWorkflowTest
{   // GET /approvals/inbox: head da so‘rov bor; procurement va otherHead da yo‘q
}
public function test_dashboard_counts_requests_awaiting_edo_letter(): void         // DashboardTest
{   // management: data.kpi.requests_awaiting_edo_letter === 1; data.kpi.requests_awaiting_management mavjud emas
}
```

- [ ] **Step 2: Testlar yiqilishini ko‘rish**

Run: `make test-backend args="--filter 'NotificationsTest|DashboardTest|ApprovalWorkflowTest'"`
Expected: yangi 5 test FAIL.

- [ ] **Step 3: Amalga oshirish**
  - `ProcurementNotifications::request()`:
    - `to_status === 'procurement_agreed'` bo‘lganda: `action === 'return_from_ssc'` bo‘lsa — `request.returned_by_ssc`, qabul qiluvchilar `withPermission('purchase_requests.send_to_ssc', org, dept)` va muallif; aks holda — `request.awaiting_edo_letter`, faqat `send_to_ssc` egalari;
    - `sent_to_ssc` da mavjud `assignment.new` ga qo‘shimcha ravishda muallifga `request.sent_to_ssc` yuboriladi;
    - `management_*` tarmoqlari olib tashlanadi.
  - `ApprovalInboxService::REQUEST_STATUSES`: `'procurement_agreed' => 'purchase_requests.send_to_ssc'`, `management_review` olib tashlanadi.
  - `DashboardService::requestKpi()`: `awaiting_edo_letter` = `procurement_agreed` holatidagilar soni.

- [ ] **Step 4: Testlarni o‘tkazish va to‘liq suite**

Run: `make test-backend`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add -- <shu task «Files» ro‘yxatidagi yo‘llar>
git commit -m "Notify department heads to send the EDO letter; update inbox and dashboard"
```

---

### Task 4: Ombordagi o‘xshash TMBlarni qidirish (backend)

**Files:**
- Create: `backend/app/Services/Stock/StockText.php` (normallashtirish, tokenlar, ball)
- Create: `backend/app/Services/Stock/SimilarStockFinder.php`
- Modify: `backend/app/Http/Controllers/Api/V1/PurchaseRequestStockController.php`, `backend/routes/api.php`
- Test: `backend/tests/Unit/StockTextTest.php`, `backend/tests/Feature/Warehouse/SimilarStockTest.php`

**Interfaces:**
- Produces:
  - `StockText::normalize(string $s): string`, `StockText::tokens(string $s): array<string>`, `StockText::score(string $query, string $name, ?string $code = null): float` (0..1).
  - `SimilarStockFinder::find(string $query, ?int $excludeCatalogItemId, ?int $unitId, int $limit = 10): array<int, array{catalog_item_id:int, code:?string, name:string, unit:?string, unit_id:int, warehouse_id:int, warehouse:string, available_quantity:string, score:int, same_unit:bool}>`. `score` — 0..100 oralig‘idagi butun son, `same_unit` — `unit_id === $unitId`.
  - `SimilarStockFinder::defaultQuery(PurchaseRequestItem $item): string` — `trim($item->name.' '.mb_substr((string) $item->specifications, 0, 120))`.
  - `GET /api/v1/purchase-requests/{pr}/items/{item}/similar-stock?q=` (`scopeBindings` guruhida, `authorize('stockCheck')`) → `{data: {query: string, results: [...]}}`. `q` yo‘q yoki bo‘sh bo‘lsa, `defaultQuery` ishlatiladi.

**Algoritm** (testlar to‘liq belgilamaydigan qism):
```
normalize:
  mb_strtolower; ё→е; apostroflar (‘ ’ ʻ ʼ ' `) o‘chiriladi;
  kirill harflari lotin «ko‘rinishdosh»iga: а→a в→b е→e к→k м→m н→h о→o р→p с→c т→t у→y х→x
tokens:
  [^\p{L}\p{N}] → bo‘sh joy; harf↔raqam chegarasida bo‘linadi;
  uzunligi < 2 bo‘lgan tokenlar tashlanadi;
  stop-so‘zlar (normallashtirilgan): для на по из от до без или; takrorlar olib tashlanadi
token mosligi:
  raqam ↔ raqam — faqat teng bo‘lsa;
  harf ↔ harf — teng bo‘lsa, yoki ikkalasining uzunligi ≥ 4 va umumiy prefiksi ≥ min(5, qisqasining uzunligi)
vazn:
  raqam tokeni 1.5, harf tokeni 1.0
score:
  so‘rovdagi biror token katalog kodiga (kichik harfda) teng bo‘lsa — 1.0;
  aks holda Σ(mos kelgan so‘rov tokenlari vazni) / min(W(so‘rov), W(nom)), ko‘pi bilan 1.0;
  so‘rovda token bo‘lmasa — 0
find:
  faol va o‘chirilmagan omborlar × o‘chirilmagan katalog TMBlari, bunda quantity − reserved_quantity > 0
  va catalog_item_id ≠ exclude; ->cursor() bilan o‘qiladi;
  score ≥ 0.5 bo‘lganlar olinadi; tartib: score ↓, mavjud miqdor ↓, nom ↑; limit
```

- [ ] **Step 1: Muvaffaqiyatsiz unit testlarni yozish** (`tests/Unit/StockTextTest.php`)

```php
public function test_cyrillic_lookalikes_and_case_normalize_equally(): void
{
    $this->assertSame(StockText::tokens('Тонер НР 1010'), StockText::tokens('тонер hp 1010'));
    $this->assertSame(StockText::tokens('АВТОМАТ'), StockText::tokens('Автомат'));
}
public function test_tokens_split_letters_digits_and_drop_noise(): void
{
    $this->assertSame(['abtomat', '63', 'kд', 'lp', 'ka', '25'], StockText::tokens('Автомат -63 6kд lP х-ка С 25А'));
}
public function test_scores(): void
{
    $this->assertSame(1.0, StockText::score('Тонер НР 1010', 'Тонер HP 1010 (100 гр)'));
    $this->assertGreaterThanOrEqual(0.5, StockText::score('Автоматический выключатель 25А', 'Автомат -63 6kд lP х-ка С 25А'));
    $this->assertSame(0.0, StockText::score('Автоматический выключатель 25А', 'Анкерный болт М8х100'));
    $this->assertSame(1.0, StockText::score('72561', 'Вал зарядный для H P LJ 1005', '72561'));
    $this->assertSame(0.0, StockText::score('  ,, - ', 'Тонер HP 1010'));
}
```

- [ ] **Step 2: Testlar yiqilishini ko‘rish**

Run: `make test-backend args="--filter StockTextTest"`
Expected: FAIL — `StockText` sinfi topilmadi.

- [ ] **Step 3: `StockText` ni yuqoridagi algoritm bo‘yicha yozish**

- [ ] **Step 4: Unit testlarni o‘tkazish**

Run: `make test-backend args="--filter StockTextTest"`
Expected: PASS.

- [ ] **Step 5: Muvaffaqiyatsiz feature testlarni yozish** (`tests/Feature/Warehouse/SimilarStockTest.php`)

Ma’lumot: faol omborda «Тонер HP 1010 (100 гр)» (5 dona), «Вал зарядный для HP LJ 1010» (15), «Анкерный болт М8х100» (50), «Тонер HP 1005 (65 гр)» (0 — mavjud emas). Nofaol omborda «Тонер HP 1010 Original» (3). So‘rov bandi katalogsiz: name «Тонер», specifications «Тонер НР 1010 (100 гр)».

```php
public function test_suggests_similar_stock_by_item_name(): void
{   // GET similar-stock → data.query === 'Тонер Тонер НР 1010 (100 гр)'
    // results.0.name === 'Тонер HP 1010 (100 гр)', results.0.score === 100
    // natijalar nomlarida 'болт', '1005', 'Original' yo‘q
}
public function test_custom_query_and_exact_catalog_item_is_excluded(): void
{   // katalogga bog‘langan band (catalog_item_id = X, omborda bor); q=болт → 'Анкерный болт М8х100' bor; X hech qachon natijada yo‘q
}
public function test_requires_stock_permission_and_scope(): void
{   // otherHead → 403; q='  ,, ' → data.results === []
}
```

- [ ] **Step 6: `SimilarStockFinder`, controller’dagi `similar()` metodi va route’ni yozish, keyin testlarni o‘tkazish**

Run: `make test-backend args="--filter 'SimilarStockTest|StockTextTest'"`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add -- <shu task «Files» ro‘yxatidagi yo‘llar>
git commit -m "Suggest similar stock items by normalized name matching"
```

---

### Task 5: O‘xshash TMBni rezerv qilish (backend)

**Files:**
- Modify: `backend/app/Http/Requests/PurchaseRequest/ReserveRequest.php`, `backend/app/Http/Controllers/Api/V1/PurchaseRequestStockController.php`, `backend/app/Services/Purchasing/PurchaseRequestService.php`
- Test: `backend/tests/Feature/PurchaseRequest/RequestReservationTest.php`

**Interfaces:**
- Consumes: `similar-stock` natijasidagi `catalog_item_id` va `warehouse_id` (Task 4).
- Produces:
  - `POST .../items/{item}/reserve` ixtiyoriy `catalog_item_id` qabul qiladi (`nullable|integer|exists:catalog_items,id`).
  - `PurchaseRequestService::reserve(PurchaseRequestItem $item, Warehouse $warehouse, string $quantity, bool $matchConfirmed, User $user, ?CatalogItem $stockItem = null): StockReservation`.

- [ ] **Step 1: Muvaffaqiyatsiz testlarni yozish**

```php
public function test_reserve_similar_stock_item_for_non_catalog_line(): void
{   // katalogsiz band (unit шт, quantity 20); o‘xshash katalog TMBsi (unit шт, omborda 15)
    // reserve {warehouse_id, catalog_item_id, quantity: 10, match_confirmed: true} → 201
    // rezerv catalog_item_id = o‘xshash TMB; band reserved_quantity '10.000', purchase_quantity '10.000'
    // stock_balances.reserved_quantity '10.000'
}
public function test_reserve_similar_rejects_different_unit(): void
{   // o‘xshash TMB unit кг → 422, code 'unit_mismatch'
}
public function test_non_catalog_line_without_chosen_stock_item_still_fails(): void
{   // catalog_item_id berilmagan → 422, code 'not_catalog_item'
}
```

- [ ] **Step 2: Testlar yiqilishini ko‘rish**

Run: `make test-backend args="--filter RequestReservationTest"`
Expected: yangi 3 test FAIL.

- [ ] **Step 3: Amalga oshirish**
  - `$target = $stockItem ?? $item->catalogItem`. `null` bo‘lsa — `not_catalog_item`, xabari: `'Ombordan rezerv qilish uchun ombordagi TMBni tanlang.'`.
  - `$stockItem` berilgan va `unit_id !== $item->unit_id` bo‘lsa — `BusinessRuleException(__('Tanlangan TMB o‘lchov birligi so‘rovdagidan farq qiladi.'), [], 'unit_mismatch')`.
  - `StockService::reserve($warehouse, $target, ...)` chaqiriladi.
  - Agar `$target->id !== $item->catalog_item_id` bo‘lsa, log properties’ga `'stock_item' => $target->name` qo‘shiladi.
  - Controller `catalog_item_id` bo‘yicha `CatalogItem` ni topib uzatadi.

- [ ] **Step 4: Testlarni o‘tkazish va to‘liq suite**

Run: `make test-backend`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add -- <shu task «Files» ro‘yxatidagi yo‘llar>
git commit -m "Allow reserving a confirmed similar stock item"
```

---

### Task 6: Frontend — so‘rov sahifasida «SSCga yuborish» va EDO xati

**Files:**
- Create: `frontend/src/pages/purchase-requests/edoFiles.ts`, `frontend/src/pages/purchase-requests/edoFiles.test.ts`
- Create: `frontend/src/pages/purchase-requests/SendToSscModal.tsx`
- Create: `frontend/src/components/documents/EdoLetterCard.tsx`
- Modify: `frontend/src/pages/purchase-requests/PurchaseRequestDetailPage.tsx`, `frontend/src/types/api.ts`, `frontend/src/pages/dashboard/DashboardPage.tsx`, `frontend/src/layout/navigation.ts`, `frontend/src/i18n/locales/uz/*` (tegishli fayllar)

**Interfaces:**
- Consumes: `send-to-ssc` endpoint’i va `edo_letter` payload’i (Task 1), KPI `requests_awaiting_edo_letter` (Task 3).
- Produces:
  - `export interface EdoLetter { number: string; date: string; files: { id: number; title: string; original_name: string; size: number; download_url: string }[] }`. `PurchaseRequest.edo_letter?: EdoLetter | null`, `DashboardKpi.requests_awaiting_edo_letter?: number`.
  - `export const EDO_MAX_FILES = 10; export const EDO_MAX_TOTAL_BYTES = 25 * 1024 * 1024;`
  - `export function validateEdoFiles(files: File[]): 'requests.edo.filesRequired' | 'requests.edo.tooMany' | 'requests.edo.tooLarge' | null`.
  - `<EdoLetterCard letter={EdoLetter} />` — Task 7 da qayta ishlatiladi.

- [ ] **Step 1: Muvaffaqiyatsiz testni yozish** (`edoFiles.test.ts`)

```ts
const f = (bytes: number) => new File([new Uint8Array(bytes)], 'x.pdf', { type: 'application/pdf' });
it('requires at least one file', () => expect(validateEdoFiles([])).toBe('requests.edo.filesRequired'));
it('limits count', () => expect(validateEdoFiles(Array.from({ length: 11 }, () => f(10)))).toBe('requests.edo.tooMany'));
it('limits total size', () => expect(validateEdoFiles([f(13 * 1024 * 1024), f(13 * 1024 * 1024)])).toBe('requests.edo.tooLarge'));
it('accepts valid set', () => expect(validateEdoFiles([f(1000), f(2000)])).toBeNull());
```

- [ ] **Step 2: Testning yiqilishini ko‘rish**

Run: `cd frontend && npx vitest run src/pages/purchase-requests/edoFiles.test.ts`
Expected: FAIL — modul topilmadi.

- [ ] **Step 3: `edoFiles.ts`, modal, karta va sahifa o‘zgarishlarini yozish**
  - `SendToSscModal` (props: `{ request: PurchaseRequest; onClose(): void; onDone(): void }`):
    - maydonlar: Mantine `FileInput multiple` (har bir fayl nomi va hajmi ko‘rsatiladi), `TextInput` «Xat raqami», `DateInput` «Xat sanasi» (`maxDate` — bugun, standart — bugun), `Textarea` «Izoh»;
    - yuborishdan oldin `validateEdoFiles`; xato bo‘lsa, maydon ostida `t(key)` ko‘rsatiladi;
    - so‘rov `FormData` bilan yuboriladi: `files[]`, `letter_number`, `letter_date` (`YYYY-MM-DD`), `comment`, `expected_status`;
    - server xatolari (`files`, `files.N`, `letter_number`, `letter_date`) maydonlarga joylanadi, 409 bo‘lsa — toast va `onDone()`.
  - `PurchaseRequestDetailPage`:
    - `send_to_ssc` amali `WorkflowActions` ga beriladigan ro‘yxatdan chiqariladi;
    - amal mavjud bo‘lsa, alohida asosiy tugma «EDO xati bilan SSCga yuborish» chiqadi va modalni ochadi;
    - `pr.edo_letter` bo‘lsa, `EdoLetterCard` ko‘rsatiladi: raqam, sana, fayllar ro‘yxati, yuklab olish `openFile(download_url)` orqali.
  - Dashboard: `awaitingManagement` plitkasi o‘rniga `awaitingEdoLetter` (`/purchase-requests?status=procurement_agreed` ga havola). `navigation.ts` da `approve_management` o‘rniga `purchase_requests.send_to_ssc` yoziladi. Ishlatilmay qolgan i18n kalitlari olib tashlanadi.

- [ ] **Step 4: Tekshirish**

Run: `cd frontend && npm test && npm run lint && npm run typecheck`
Expected: PASS. So‘ng ishlab turgan ilovada (`http://localhost:8088`, demo hisoblar): bo‘lim boshlig‘i bilan agreed so‘rovni 2 ta fayl bilan yuborish; 26 MB dan katta to‘plamda modal xabari chiqishi va so‘rov yuborilmasligi tekshiriladi.

- [ ] **Step 5: Commit**

```bash
git add -- <shu task «Files» ro‘yxatidagi yo‘llar>
git commit -m "Add Send to SSC with EDO letter files on the request page"
```

---

### Task 7: Frontend — SSC topshiriq sahifasi (EDO xati, tasdiq belgisi, qaytarish)

**Files:**
- Modify: `frontend/src/pages/procurement/ProcurementAssignmentDetailPage.tsx`, `frontend/src/types/api.ts`, `frontend/src/i18n/locales/uz/*`

**Interfaces:**
- Consumes: `EdoLetterCard` (Task 6), `accept` endpoint’idagi `letter_verified`, `return` endpoint’i, `edo_letter` va `can.return` (Task 2).
- Produces: `ProcurementAssignment.edo_letter?: EdoLetter | null`, `can.return: boolean`.

- [ ] **Step 1: Amalga oshirish**
  - `a.edo_letter` bo‘lsa, ma’lumot paneli tepasida `EdoLetterCard` chiqadi.
  - `ResponsibleModal` `accept` rejimida `Checkbox` «EDO xati so‘rovga mos» (majburiy) chiqadi. Belgilanmaguncha tugma `disabled`, so‘rovga `letter_verified: true` qo‘shiladi, server xatosi `errors.letter_verified` checkbox ostida ko‘rsatiladi.
  - `can.return` bo‘lsa, `color="orange"` «Qaytarish» tugmasi chiqadi. U `ReturnModal` ni ochadi: majburiy izoh, `POST /procurement-assignments/{id}/return`, muvaffaqiyatda toast va `refresh()`.
  - Tizim xati tugmasi (`a.letter`) o‘zgarishsiz qoladi.

- [ ] **Step 2: Tekshirish**

Run: `cd frontend && npm test && npm run lint && npm run typecheck`
Expected: PASS. Ilovada SSC xodimi bilan quyidagilar tekshiriladi: belgisiz qabul qilib bo‘lmaydi; qaytarish izohsiz yuborilmaydi; qaytarilgan so‘rov bo‘lim boshlig‘ida yana «SSCga yuborish» bilan chiqadi.

- [ ] **Step 3: Commit**

```bash
git add -- <shu task «Files» ro‘yxatidagi yo‘llar>
git commit -m "Show EDO letter to SSC, require confirmation on accept, add return"
```

---

### Task 8: Frontend — ombor oynasida «O‘xshash TMBlar»

**Files:**
- Modify: `frontend/src/pages/purchase-requests/RequestItemsTab.tsx` (`StockModal`), `frontend/src/types/api.ts`, `frontend/src/i18n/locales/uz/*`

**Interfaces:**
- Consumes: `similar-stock` endpoint’i (Task 4), `reserve` endpoint’idagi `catalog_item_id` (Task 5).
- Produces: `SimilarStockRow` va `SimilarStockResult { query: string; results: SimilarStockRow[] }` turlari (maydonlar Task 4 dagi `find()` qatori bilan bir xil).

- [ ] **Step 1: Amalga oshirish**
  - Tanlov holati bitta: `{ warehouseId: number; catalogItemId: number | null; available: number } | null`. Aniq moslik jadvalidagi radio `catalogItemId: null` qo‘yadi.
  - Aniq moslik jadvali ostida «O‘xshash TMBlar» bo‘limi:
    - `TextInput` boshlang‘ich qiymati — birinchi javobdagi `query`, keyingi o‘zgarishlar `useDebouncedValue(…, 400)` bilan `?q=` qilib qayta so‘raladi;
    - jadval ustunlari: radio, nomi va kodi, ombor, mavjud miqdor va birligi, `Badge` `${score}%`;
    - `!same_unit` yoki `available_quantity <= 0` bo‘lgan qator radiosi `disabled`, tooltip — `'O‘lchov birligi boshqa'`;
    - natija bo‘lmasa — `'O‘xshash TMB topilmadi'`;
    - bo‘lim ostida eslatma: `'Taklif avtomatik — tanlashdan oldin texnik xususiyatlarini solishtiring.'`.
  - Rezerv bloki (miqdor, «mos keladi» belgisi, tugma) `can.reserve` bo‘lsa va istalgan ro‘yxatdan tanlov bor bo‘lsa ko‘rsatiladi. Miqdorning `max` qiymati — `min(free, selection.available)`. So‘rovga `catalog_item_id` faqat o‘xshash TMB tanlanganda qo‘shiladi.
  - Katalogsiz bandlarda aniq moslik bo‘limida `noStock` xabari qoladi, o‘xshashlar bo‘limi baribir ishlaydi.

- [ ] **Step 2: Tekshirish**

Run: `cd frontend && npm test && npm run lint && npm run typecheck`
Expected: PASS. Ilovada qoralama so‘rov bandi uchun: o‘xshashlar chiqadi; qidiruv so‘zi o‘zgarsa ro‘yxat yangilanadi; boshqa birlikdagi qatorni tanlab bo‘lmaydi; o‘xshash TMB rezerv qilinadi va xarid miqdori kamayadi.

- [ ] **Step 3: Commit**

```bash
git add -- <shu task «Files» ro‘yxatidagi yo‘llar>
git commit -m "Show similar stock suggestions in the stock check dialog"
```

---

### Task 9: Hujjatlar va ochiq tavsif sahifasi

**Files:**
- Modify: `ASSUMPTIONS.md` (C3, C5, D2–D4, D6, E8, F9; SSC qaytarishi uchun yangi E9), `API_SPEC.md` (3 ta yangi endpoint, `accept` dagi `letter_verified`, reserve’dagi `catalog_item_id`), `DATABASE.md` (`approvals.stage` da `management` — faqat tarix; `edo_letter` turi; `letter_number`/`letter_date` endi EDO xatiniki), `ARCHITECTURE.md` (§2 qoida 2: `followUp` endi ishlatilmaydi; §5: `StockMatcher` → `SimilarStockFinder`), `README.md` (oqim tavsifi)
- Modify: `frontend/src/i18n/locales/uz/landing.ts`, `frontend/src/pages/landing/LandingPage.tsx`, `frontend/src/pages/landing/LandingPage.test.tsx` (kerak bo‘lsa)

- [ ] **Step 1: Hujjatlarni yangi oqimga moslash.** Oqim: bo‘lim boshlig‘i → xaridlar bo‘limi → bo‘lim boshlig‘i EDO xati bilan SSCga yuboradi → SSC tekshiradi (qabul qiladi yoki qaytaradi). Ochiq sahifadagi «Rahbar tasdig‘i» qadami «EDO xati bilan SSCga yuborish» ga almashtiriladi. «Rahbariyat» roli matni — monitoring va hisobotlar.

- [ ] **Step 2: Tekshirish**

Run: `cd frontend && npm test && npm run lint && npm run typecheck`, keyin `grep -rn "Rahbar tasdig\|rahbariyatga yuborish" frontend/src ASSUMPTIONS.md README.md API_SPEC.md`
Expected: testlar PASS. `grep` natijasi faqat tarixga oid qasddan qoldirilgan joylarni ko‘rsatadi.

- [ ] **Step 3: Commit**

```bash
git add -- ASSUMPTIONS.md API_SPEC.md DATABASE.md ARCHITECTURE.md README.md frontend/src/i18n/locales/uz/landing.ts frontend/src/pages/landing
git commit -m "Document the EDO letter flow and update the public overview page"
```
