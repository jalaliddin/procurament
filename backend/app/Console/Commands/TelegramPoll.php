<?php

namespace App\Console\Commands;

use App\Services\Notifications\TelegramClient;
use App\Services\Notifications\TelegramLinkService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/** Webhook o‘rnatib bo‘lmaydigan muhit uchun: botga kelgan `/start <kod>` xabarlarini long polling bilan olish. */
class TelegramPoll extends Command
{
    protected $signature = 'telegram:poll {--once : Bir marta tekshirib chiqish}';

    protected $description = 'Telegram bot yangilanishlarini (bog‘lash kodlarini) polling orqali qabul qilish';

    public function handle(TelegramClient $telegram, TelegramLinkService $links): int
    {
        if (! $telegram->isConfigured()) {
            $this->error('TELEGRAM_BOT_TOKEN sozlanmagan.');

            return self::FAILURE;
        }

        do {
            $offset = (int) Cache::get('telegram:update_offset', 0);
            try {
                $updates = $telegram->getUpdates($offset, $this->option('once') ? 0 : 25);
            } catch (Throwable $e) {
                $this->error('getUpdates xatosi: '.$e->getMessage());
                if ($this->option('once')) {
                    return self::FAILURE;
                }
                sleep(5);

                continue;
            }
            foreach ($updates as $update) {
                $links->handleUpdate($update);
                Cache::forever('telegram:update_offset', ((int) $update['update_id']) + 1);
            }
        } while (! $this->option('once'));

        return self::SUCCESS;
    }
}
