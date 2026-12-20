<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Services\Audit\ActivityLogger;
use App\Services\Notifications\TelegramClient;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends Controller
{
    public function __construct(private readonly SettingsService $settings, private readonly ActivityLogger $logger) {}

    public function index(): JsonResponse
    {
        $this->authorize('settings.manage');
        $values = $this->settings->all();
        $items = collect(SettingsService::definitions())->map(fn ($def, $key) => [
            'key' => $key, 'label' => $def['label'], 'group' => $def['group'], 'value' => $values[$key],
        ])->values();

        return response()->json(['data' => $items, 'meta' => [
            'telegram_configured' => filled(config('procurement.telegram.token')),
            'telegram_bot_username' => config('procurement.telegram.username'),
        ]]);
    }

    public function update(Request $request): JsonResponse
    {
        $this->authorize('settings.manage');
        $rules = [];
        foreach (SettingsService::definitions() as $key => $def) {
            $rules[str_replace('.', '__', $key)] = array_map(fn ($r) => $r === 'required' ? 'sometimes' : $r, $def['rules']);
        }
        // Kalitlarda nuqta bor — validatsiya uchun vaqtincha "__" ga almashtiramiz
        $input = collect($request->all())->mapWithKeys(fn ($v, $k) => [str_replace('.', '__', $k) => $v])->all();
        $validated = validator($input, $rules)->validate();
        $values = collect($validated)->mapWithKeys(fn ($v, $k) => [str_replace('__', '.', $k) => $v])->all();

        $before = array_intersect_key($this->settings->all(), $values);
        $this->settings->set($values);
        $this->logger->log('settings.updated', null, ['properties' => ['before' => $before, 'after' => $values]]);

        return $this->index();
    }

    /** Administrator o‘z bog‘langan chatiga test xabar yuboradi (sozlamani tekshirish uchun, sinxron). */
    public function telegramTest(Request $request, TelegramClient $telegram): JsonResponse
    {
        $this->authorize('settings.manage');
        if (! $telegram->isConfigured()) {
            throw new BusinessRuleException(__('TELEGRAM_BOT_TOKEN sozlanmagan.'), [], 'telegram_not_configured');
        }
        $account = $request->user()->telegramAccount()->first();
        if (! $account?->isLinked()) {
            throw new BusinessRuleException(__('Avval profil sahifasida Telegram hisobingizni bog‘lang.'), [], 'telegram_not_linked');
        }
        $response = $telegram->sendMessage($account->chat_id, '✅ <b>procurament</b>: test xabar. Telegram bildirishnomalari ishlayapti.');
        if (! $response->successful()) {
            throw new BusinessRuleException(__('Telegram xabar yuborilmadi: :error', ['error' => (string) $response->json('description', 'HTTP '.$response->status())]), [], 'telegram_failed');
        }

        return response()->json(['message' => __('Test xabar yuborildi')]);
    }
}
