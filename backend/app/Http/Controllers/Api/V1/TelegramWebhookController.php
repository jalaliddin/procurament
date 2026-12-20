<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Notifications\TelegramLinkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Telegram webhook. `X-Telegram-Bot-Api-Secret-Token` sarlavhasi `.env` dagi TELEGRAM_WEBHOOK_SECRET bilan
 * mos kelishi shart; sir sozlanmagan bo‘lsa endpoint yopiq (404).
 */
class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request, TelegramLinkService $links): JsonResponse
    {
        $secret = (string) config('procurement.telegram.webhook_secret');
        abort_if($secret === '', 404);
        abort_unless(hash_equals($secret, (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);

        $links->handleUpdate($request->all());

        return response()->json(['ok' => true]);
    }
}
