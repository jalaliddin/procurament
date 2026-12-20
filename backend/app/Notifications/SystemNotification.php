<?php

namespace App\Notifications;

use App\Models\User;
use App\Notifications\Channels\TelegramChannel;
use App\Services\Notifications\NotificationPreferenceService;
use App\Services\Notifications\TelegramClient;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Yagona bildirishnoma turi: `event` + tayyor matn maydonlari. Kanallar foydalanuvchi sozlamasidan:
 * tizim ichida (database) va Telegram (yoqilgan va bog‘langan bo‘lsa). Email — `mail` kanalini qo‘shish kifoya.
 */
class SystemNotification extends Notification
{
    use Queueable;

    /** @param array<string, mixed> $payload */
    public function __construct(public readonly string $event, public readonly array $payload) {}

    /** @param User $notifiable */
    public function via(object $notifiable): array
    {
        $prefs = app(NotificationPreferenceService::class)->channels($notifiable, $this->event);
        $channels = [];
        if ($prefs['database']) {
            $channels[] = 'database';
        }
        if ($prefs['telegram'] && app(TelegramClient::class)->isEnabled() && $notifiable->telegramAccount?->isLinked()) {
            $channels[] = TelegramChannel::class;
        }

        return $channels;
    }

    public function databaseType(object $notifiable): string
    {
        return $this->event;
    }

    public function toArray(object $notifiable): array
    {
        return $this->payload;
    }

    /** Telegram uchun HTML matn (barcha qiymatlar ekranlangan). */
    public function toTelegram(object $notifiable): string
    {
        $p = $this->payload;
        $lines = ['<b>'.e((string) $p['title']).'</b>'];
        if (! empty($p['number']) || ! empty($p['subject_title'])) {
            $lines[] = e(trim(($p['number'] ?? '').' — '.($p['subject_title'] ?? ''), ' —'));
        }
        if (! empty($p['body'])) {
            $lines[] = e((string) $p['body']);
        }
        if (! empty($p['status_label'])) {
            $lines[] = 'Holat: '.e((string) $p['status_label']);
        }
        if (! empty($p['actor'])) {
            $lines[] = 'Kim: '.e((string) $p['actor']);
        }
        if (! empty($p['comment'])) {
            $lines[] = 'Izoh: «'.e(mb_strimwidth((string) $p['comment'], 0, 500, '…')).'»';
        }
        if (! empty($p['link'])) {
            $lines[] = '<a href="'.e(config('procurement.frontend_url').$p['link']).'">Tizimda ochish</a>';
        }

        return implode("\n", $lines);
    }
}
