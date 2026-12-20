<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\TelegramAccount;
use App\Services\Notifications\NotificationPreferenceService;
use App\Services\Notifications\TelegramClient;
use App\Services\Notifications\TelegramLinkService;
use App\Support\NotificationEvents;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Profil: bildirishnoma sozlamalari va Telegram bog‘lash. */
class ProfileNotificationController extends Controller
{
    public function __construct(
        private readonly NotificationPreferenceService $preferences,
        private readonly TelegramLinkService $links,
        private readonly TelegramClient $telegram,
    ) {}

    public function preferences(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->preferences->forUser($request->user())]);
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $data = $request->validate([
            'preferences' => ['required', 'array', 'max:100'],
            'preferences.*.event' => ['required', 'string', 'distinct', Rule::in(array_keys(NotificationEvents::EVENTS))],
            'preferences.*.via_database' => ['required', 'boolean'],
            'preferences.*.via_telegram' => ['required', 'boolean'],
        ]);
        $this->preferences->save($request->user(), $data['preferences']);

        return response()->json(['data' => $this->preferences->forUser($request->user()), 'message' => __('Sozlamalar saqlandi')]);
    }

    public function telegram(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->status($request->user()->telegramAccount()->first())]);
    }

    public function link(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->links->createCode($request->user()) + $this->status($request->user()->telegramAccount()->first())]);
    }

    public function unlink(Request $request): JsonResponse
    {
        $this->links->unlink($request->user());

        return response()->json(['data' => $this->status($request->user()->telegramAccount()->first()), 'message' => __('Telegram bog‘lanishi o‘chirildi')]);
    }

    private function status(?TelegramAccount $account): array
    {
        return [
            'configured' => $this->telegram->isConfigured() && (bool) $this->telegram->botUsername(),
            'enabled' => $this->telegram->isEnabled(),
            'bot_username' => $this->telegram->botUsername(),
            'linked' => (bool) $account?->chat_id,
            'active' => (bool) $account?->isLinked(),
            'username' => $account?->username,
            'linked_at' => $account?->linked_at?->toIso8601ZuluString(),
        ];
    }
}
