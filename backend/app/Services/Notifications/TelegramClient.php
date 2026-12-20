<?php

namespace App\Services\Notifications;

use App\Services\SettingsService;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Telegram Bot API (Laravel HTTP client, SDK’siz). Token faqat `.env` dan olinadi. */
class TelegramClient
{
    public function __construct(private readonly SettingsService $settings) {}

    public function isConfigured(): bool
    {
        return filled(config('procurement.telegram.token'));
    }

    /** Token bor va administrator sozlamada yoqqan. */
    public function isEnabled(): bool
    {
        return $this->settings->telegramEnabled();
    }

    public function botUsername(): ?string
    {
        return config('procurement.telegram.username') ?: null;
    }

    public function sendMessage(string $chatId, string $html): Response
    {
        return $this->call('sendMessage', [
            'chat_id' => $chatId,
            'text' => $html,
            'parse_mode' => 'HTML',
            'disable_web_page_preview' => true,
        ]);
    }

    /** @return array<int, array<string, mixed>> */
    public function getUpdates(int $offset, int $timeout = 25): array
    {
        $response = Http::timeout($timeout + 10)->post($this->url('getUpdates'), [
            'offset' => $offset,
            'timeout' => $timeout,
            'allowed_updates' => ['message'],
        ]);
        $response->throw();

        return (array) $response->json('result', []);
    }

    private function call(string $method, array $payload): Response
    {
        return Http::timeout(15)->asJson()->post($this->url($method), $payload);
    }

    private function url(string $method): string
    {
        return rtrim((string) config('procurement.telegram.api_url'), '/').'/bot'.config('procurement.telegram.token').'/'.$method;
    }
}
