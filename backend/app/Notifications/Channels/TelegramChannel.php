<?php

namespace App\Notifications\Channels;

use App\Jobs\SendTelegramMessage;
use App\Models\User;
use App\Notifications\SystemNotification;
use Illuminate\Notifications\Notification;

/** Telegram xabari queue orqali yuboriladi (retry va xato logi — SendTelegramMessage). */
class TelegramChannel
{
    /** @param User $notifiable */
    public function send(object $notifiable, Notification $notification): void
    {
        $account = $notifiable->telegramAccount;
        if (! $account?->isLinked() || ! $notification instanceof SystemNotification) {
            return;
        }
        SendTelegramMessage::dispatch($account->id, $notification->toTelegram($notifiable))->afterCommit();
    }
}
