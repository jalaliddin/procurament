<?php

namespace App\Jobs;

use App\Models\TelegramAccount;
use App\Services\Notifications\TelegramClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Telegram xabarini yuborish. Vaqtinchalik xatolarda (tarmoq, 429, 5xx) qayta urinadi; foydalanuvchi
 * botni bloklagan bo‘lsa (403) yoki chat topilmasa (400) bog‘lanish o‘chiriladi va qayta urinilmaydi.
 */
class SendTelegramMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 30;

    public function __construct(public readonly int $accountId, public readonly string $text) {}

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function handle(TelegramClient $telegram): void
    {
        $account = TelegramAccount::query()->find($this->accountId);
        if (! $account?->isLinked() || ! $telegram->isEnabled()) {
            return;
        }

        $response = $telegram->sendMessage($account->chat_id, $this->text);
        if ($response->successful()) {
            return;
        }

        $status = $response->status();
        if (in_array($status, [400, 403], true)) {
            $account->update(['is_active' => false]);
            Log::warning('Telegram: chat yetib bo‘lmaydi, bog‘lanish o‘chirildi', ['account_id' => $account->id, 'status' => $status, 'error' => $response->json('description')]);
            $this->fail(new RuntimeException('Telegram chat unreachable: '.$status));

            return;
        }

        if ($status === 429 && ($retry = (int) $response->json('parameters.retry_after'))) {
            $this->release(min($retry, 3600));

            return;
        }

        throw new RuntimeException('Telegram sendMessage xatosi: HTTP '.$status);
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Telegram xabari yuborilmadi', ['account_id' => $this->accountId, 'error' => $e?->getMessage()]);
    }
}
