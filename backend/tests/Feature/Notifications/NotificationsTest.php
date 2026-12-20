<?php

namespace Tests\Feature\Notifications;

use App\Models\AnnualPlan;
use App\Models\AnnualPlanItem;
use App\Models\ProcurementAssignment;
use App\Models\ProcurementStage;
use App\Models\PurchaseRequest;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\PurchasingFixtures;
use Tests\TestCase;

class NotificationsTest extends TestCase
{
    use PurchasingFixtures;

    /** Telegram API soxta javobi: [body, status] */
    private array $telegramResponse = [['ok' => true, 'result' => []], 200];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPurchasing();
        Storage::fake('local');
        Http::fake(['api.telegram.org/*' => fn () => Http::response(...$this->telegramResponse)]);
    }

    public function test_request_chain_notifies_only_responsible_people(): void
    {
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);

        $this->act($this->staff, $request, 'submit')->assertOk();
        $this->assertEvents($this->head, ['request.submitted']);
        $this->assertEvents($this->otherHead, []);
        $this->assertEvents($this->staff, [], 'Amalni bajargan o‘ziga xabar olmaydi');

        $data = $this->head->fresh()->notifications()->first()->data;
        $this->assertSame($request->number, $data['number']);
        $this->assertSame($request->title, $data['subject_title']);
        $this->assertSame($this->staff->name, $data['actor']);
        $this->assertSame("/purchase-requests/{$request->id}", $data['link']);

        $this->act($this->head, $request, 'approve')->assertOk();
        $this->assertEvents($this->procurement, ['request.awaiting_procurement']);
        $this->act($this->procurement, $request, 'approve')->assertOk();
        $this->assertEvents($this->head, ['request.submitted', 'request.awaiting_edo_letter']);

        $this->sendToSsc($request)->assertOk();
        $assignment = ProcurementAssignment::query()->where('purchase_request_id', $request->id)->firstOrFail();
        $this->assertEvents($this->sscUser, ['assignment.new']);
        $this->assertSame("/procurement/{$assignment->id}", $this->sscUser->fresh()->notifications()->first()->data['link']);
        $this->assertEvents($this->management, [], 'Rahbar bosqichi yo‘q');
        $this->assertEvents($this->otherHead, []);

        // API: o‘z bildirishnomalari, o‘qilgan deb belgilash, boshqanikiga kirish yo‘q
        $this->actingAs($this->head)->getJson('/api/v1/notifications?filter[unread]=1')
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonFragment(['event' => 'request.submitted'])->assertJsonFragment(['event' => 'request.awaiting_edo_letter']);
        $this->actingAs($this->head)->getJson('/api/v1/nav-counts')->assertJsonPath('data.notifications', 2);
        $id = $this->head->fresh()->notifications()->first()->id;
        $sscNotification = $this->sscUser->fresh()->notifications()->first()->id;
        $this->actingAs($this->head)->postJson("/api/v1/notifications/{$sscNotification}/read")->assertNotFound();
        $this->actingAs($this->head)->postJson("/api/v1/notifications/{$id}/read")->assertOk()->assertJsonPath('data.read_at', fn ($v) => $v !== null);
        $this->actingAs($this->head)->getJson('/api/v1/notifications/unread-count')->assertJsonPath('data.count', 1);
        $this->actingAs($this->sscUser)->postJson('/api/v1/notifications/read-all')->assertOk();
        $this->assertSame(0, $this->sscUser->fresh()->unreadNotifications()->count());
    }

    public function test_procurement_agreement_asks_department_head_for_edo_letter(): void
    {
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);
        $this->act($this->staff, $request, 'submit')->assertOk();
        $this->act($this->head, $request, 'approve')->assertOk();
        $this->act($this->procurement, $request, 'approve')->assertOk();

        $this->assertEvents($this->head, ['request.submitted', 'request.awaiting_edo_letter']);
        $this->assertEvents($this->otherHead, []);
        $this->assertEvents($this->management, []);
    }

    public function test_ssc_return_notifies_head_and_requester(): void
    {
        [, $assignment] = $this->sentToSsc();

        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/return", ['comment' => 'Xat mos emas'])->assertOk();

        $this->assertContains('request.returned_by_ssc', $this->events($this->head));
        $this->assertContains('request.returned_by_ssc', $this->events($this->staff));
        $this->assertNotContains('request.returned_by_ssc', $this->events($this->otherHead));
        $this->assertSame(1, count(array_keys($this->events($this->head), 'request.awaiting_edo_letter')), 'Qaytarishda «xat kutmoqda» takrorlanmaydi');
    }

    public function test_send_to_ssc_notifies_requester_and_ssc(): void
    {
        $this->sentToSsc();

        $this->assertEvents($this->staff, ['request.sent_to_ssc']);
        $this->assertEvents($this->sscUser, ['assignment.new']);
    }

    public function test_return_notifies_requester_with_comment_and_preferences_are_respected(): void
    {
        $this->actingAs($this->staff)->putJson('/api/v1/profile/notification-preferences', ['preferences' => [
            ['event' => 'request.rejected', 'via_database' => false, 'via_telegram' => false],
        ]])->assertOk()->assertJsonFragment(['event' => 'request.rejected', 'via_database' => false]);
        $this->actingAs($this->staff)->putJson('/api/v1/profile/notification-preferences', ['preferences' => [
            ['event' => 'unknown.event', 'via_database' => true, 'via_telegram' => true],
        ]])->assertUnprocessable();

        $plan = $this->approvedPlan([['10', '1000.00']]);
        $first = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        $this->act($this->staff, $first, 'submit')->assertOk();
        $this->act($this->head, $first, 'return', ['comment' => 'Narxni aniqlang'])->assertOk();
        $this->assertEvents($this->staff, ['request.returned']);
        $this->assertSame('Narxni aniqlang', $this->staff->fresh()->notifications()->first()->data['comment']);

        $second = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        $this->act($this->staff, $second, 'submit')->assertOk();
        $this->act($this->head, $second, 'reject', ['comment' => 'Kerak emas'])->assertOk();
        $this->assertEvents($this->staff, ['request.returned'], 'O‘chirilgan hodisa saqlanmaydi');
    }

    public function test_telegram_link_webhook_and_delivery(): void
    {
        app(SettingsService::class)->set(['telegram.enabled' => true]);

        $link = $this->actingAs($this->head)->postJson('/api/v1/profile/telegram/link')->assertOk()->json('data');
        $this->assertStringStartsWith('https://t.me/procurament_test_bot?start=', $link['deep_link']);
        $this->assertNotSame($link['code'], TelegramAccount::query()->where('user_id', $this->head->id)->value('link_token_hash'), 'Kod xeshlanib saqlanadi');

        $update = fn (string $text, string $chatType = 'private') => ['update_id' => 1, 'message' => [
            'text' => $text, 'chat' => ['id' => 777001, 'type' => $chatType], 'from' => ['id' => 777001, 'username' => 'boshliq'],
        ]];
        $this->postJson('/api/v1/telegram/webhook', $update('/start '.$link['code']))->assertForbidden();
        $this->postJson('/api/v1/telegram/webhook', $update('/start '.$link['code'], 'group'), ['X-Telegram-Bot-Api-Secret-Token' => 'test-webhook-secret'])->assertOk();
        $this->assertNull(TelegramAccount::query()->where('user_id', $this->head->id)->value('chat_id'), 'Guruh chatidan bog‘lanmaydi');
        $this->postJson('/api/v1/telegram/webhook', $update('/start '.str_repeat('a', 32)), ['X-Telegram-Bot-Api-Secret-Token' => 'test-webhook-secret'])->assertOk();
        $this->assertNull(TelegramAccount::query()->where('user_id', $this->head->id)->value('chat_id'));

        $this->postJson('/api/v1/telegram/webhook', $update('/start '.$link['code']), ['X-Telegram-Bot-Api-Secret-Token' => 'test-webhook-secret'])->assertOk();
        $this->actingAs($this->head)->getJson('/api/v1/profile/telegram')->assertJsonPath('data.linked', true)->assertJsonPath('data.username', 'boshliq');
        // Kod bir martalik
        $this->assertNull(TelegramAccount::query()->where('user_id', $this->head->id)->value('link_token_hash'));

        // So‘rov yuborilganda bo‘lim boshlig‘iga Telegram xabari (HTML ekranlangan)
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        PurchaseRequest::query()->whereKey($request->id)->update(['title' => 'Printer <b>tezkor</b>']);
        $this->act($this->staff, $request, 'submit')->assertOk();

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/sendMessage')
            && $r['chat_id'] === '777001'
            && str_contains($r['text'], $request->number)
            && str_contains($r['text'], 'Printer &lt;b&gt;tezkor&lt;/b&gt;')
            && str_contains($r['text'], 'http://localhost/purchase-requests/'.$request->id));

        // Bot bloklangan (403) — bog‘lanish nofaol bo‘ladi
        $this->telegramResponse = [['ok' => false, 'description' => 'Forbidden: bot was blocked by the user'], 403];
        $this->act($this->head, $request, 'return', ['comment' => 'Qayta']);
        $this->act($this->staff, $request, 'submit')->assertOk();
        $this->assertFalse(TelegramAccount::query()->where('user_id', $this->head->id)->value('is_active'));

        $this->actingAs($this->head)->deleteJson('/api/v1/profile/telegram')->assertOk()->assertJsonPath('data.linked', false);
    }

    /** telegram-poll servisi (docker-compose) shu buyruqni ishlatadi: webhook’siz bog‘lash. */
    public function test_telegram_poll_links_account_from_bot_update(): void
    {
        $code = $this->actingAs($this->head)->postJson('/api/v1/profile/telegram/link')->assertOk()->json('data.code');
        $this->telegramResponse = [['ok' => true, 'result' => [['update_id' => 41, 'message' => [
            'text' => '/start '.$code, 'chat' => ['id' => 777002, 'type' => 'private'], 'from' => ['id' => 777002, 'username' => 'boshliq'],
        ]]]], 200];

        $this->artisan('telegram:poll', ['--once' => true])->assertSuccessful();

        $account = TelegramAccount::query()->where('user_id', $this->head->id)->firstOrFail();
        $this->assertTrue($account->isLinked());
        $this->assertSame('777002', $account->chat_id);
        $this->assertSame(42, Cache::get('telegram:update_offset'), 'Qayta ishlangan yangilanish qayta olinmaydi');
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/sendMessage')
            && $r['chat_id'] === '777002' && str_contains($r['text'], 'bog‘landi'));
    }

    public function test_telegram_disabled_sends_nothing(): void
    {
        TelegramAccount::query()->create(['user_id' => $this->head->id, 'chat_id' => '555', 'linked_at' => now(), 'is_active' => true]);
        $plan = $this->approvedPlan([['10', '1000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '1']]);
        $this->act($this->staff, $request, 'submit')->assertOk();

        Http::assertNothingSent();
        $this->assertEvents($this->head, ['request.submitted']);
    }

    public function test_stage_change_and_responsible_assignment_notify(): void
    {
        $colleague = $this->userWithRole('ssc_specialist', ['organization_id' => $this->ssc->id]);
        [$request, $assignment] = $this->sentToSsc();

        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/accept", ['letter_verified' => true, 'responsible_id' => $colleague->id])->assertOk();
        $this->assertContains('assignment.responsible', $this->events($colleague));
        $this->assertContains('assignment.accepted', $this->events($this->staff));

        $stage = ProcurementStage::query()->where('procurement_assignment_id', $assignment->id)->orderBy('sort_order')->first();
        $this->actingAs($colleague)->putJson("/api/v1/procurement-stages/{$stage->id}", ['status' => 'in_progress'])->assertOk();
        $this->assertContains('stage.changed', $this->events($this->staff));
        $this->assertNotContains('stage.changed', $this->events($colleague), 'O‘zi o‘zgartirgan bosqich bo‘yicha xabar olmaydi');
        $body = $this->staff->fresh()->notifications()->where('type', 'stage.changed')->first()->data['body'];
        $this->assertStringContainsString($stage->name, $body);

        // Sana o‘zgarishi (holat emas) — xabar yo‘q
        $count = count($this->events($this->staff));
        $this->actingAs($colleague)->putJson("/api/v1/procurement-stages/{$stage->id}", ['status' => 'in_progress', 'planned_end_date' => now('Asia/Tashkent')->addDays(9)->toDateString()])->assertOk();
        $this->assertCount($count, $this->events($this->staff));
    }

    public function test_deadline_command_notifies_once_per_deadline(): void
    {
        [, $assignment] = $this->sentToSsc();
        $this->actingAs($this->sscUser)->postJson("/api/v1/procurement-assignments/{$assignment->id}/accept", ['letter_verified' => true, 'responsible_id' => $this->sscUser->id])->assertOk();
        $stages = ProcurementStage::query()->where('procurement_assignment_id', $assignment->id)->orderBy('sort_order')->get();
        $today = CarbonImmutable::now('Asia/Tashkent');
        $stages[0]->update(['planned_end_date' => $today->subDays(2)->toDateString()]);
        $stages[1]->update(['planned_end_date' => $today->addDay()->toDateString()]);
        $stages[2]->update(['planned_end_date' => $today->addDays(10)->toDateString()]);
        foreach ($stages->slice(3) as $stage) {
            $stage->update(['status' => 'completed', 'actual_end_date' => $today->toDateString()]);
        }
        $this->sscUser->notifications()->delete();

        $this->artisan('procurement:check-deadlines')->assertSuccessful();
        $events = $this->events($this->sscUser);
        $this->assertSame(1, count(array_keys($events, 'deadline.overdue')));
        $this->assertSame(1, count(array_keys($events, 'deadline.approaching')));
        $overdue = $this->sscUser->fresh()->notifications()->where('type', 'deadline.overdue')->first()->data;
        $this->assertStringContainsString('2 kun kechikdi', $overdue['body']);
        $this->assertEvents($this->staff, array_values(array_diff($this->events($this->staff), ['deadline.overdue', 'deadline.approaching'])), 'So‘rov muallifiga muddat xabari bormaydi');

        $this->artisan('procurement:check-deadlines')->assertSuccessful();
        $this->assertCount(count($events), $this->events($this->sscUser), 'Takroriy ishga tushirishda qayta yuborilmaydi');
    }

    public function test_plan_submission_notifies_department_approver(): void
    {
        $plan = AnnualPlan::factory()->create([
            'organization_id' => $this->org->id, 'department_id' => $this->dept->id, 'year' => 2031, 'status' => 'draft', 'created_by' => $this->staff->id,
        ]);
        AnnualPlanItem::factory()->create(['annual_plan_id' => $plan->id, 'line_no' => 1, 'unit_id' => $this->unit->id]);

        $this->actingAs($this->staff)->postJson("/api/v1/annual-plans/{$plan->id}/transitions/submit")->assertOk();
        $this->assertEvents($this->head, ['plan.submitted']);
        $this->assertEvents($this->otherHead, []);

        $this->actingAs($this->head)->postJson("/api/v1/annual-plans/{$plan->id}/transitions/return", ['comment' => 'Narxlar eskirgan'])->assertOk();
        $this->assertEvents($this->staff, ['plan.returned']);
    }

    /** @return array<int, string> */
    private function events(User $user): array
    {
        return $user->fresh()->notifications()->orderBy('created_at')->pluck('type')->all();
    }

    private function assertEvents(User $user, array $expected, string $message = ''): void
    {
        $this->assertEqualsCanonicalizing($expected, $this->events($user), $message);
    }

    /** @return array{0: PurchaseRequest, 1: ProcurementAssignment} */
    private function sentToSsc(): array
    {
        $plan = $this->approvedPlan([['10', '1500000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);
        $this->act($this->staff, $request, 'submit')->assertOk();
        $this->act($this->head, $request, 'approve')->assertOk();
        $this->act($this->procurement, $request, 'approve')->assertOk();
        $this->sendToSsc($request)->assertOk();

        return [$request->fresh(), ProcurementAssignment::query()->where('purchase_request_id', $request->id)->firstOrFail()];
    }
}
