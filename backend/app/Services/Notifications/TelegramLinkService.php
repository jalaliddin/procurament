<?php

namespace App\Services\Notifications;

use App\Exceptions\BusinessRuleException;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Telegram chat’ini foydalanuvchiga bog‘lash (F3): profil sahifasida bir martalik kod → `t.me/<bot>?start=<kod>`.
 * Bazada faqat kodning SHA-256 xeshi saqlanadi; kod 15 daqiqa amal qiladi.
 */
class TelegramLinkService
{
    public function __construct(
        private readonly TelegramClient $telegram,
        private readonly ActivityLogger $logger,
    ) {}

    /** @return array{code: string, deep_link: ?string, expires_at: string} */
    public function createCode(User $user): array
    {
        if (! $this->telegram->isConfigured() || ! $this->telegram->botUsername()) {
            throw new BusinessRuleException(__('Telegram bot sozlanmagan (TELEGRAM_BOT_TOKEN / TELEGRAM_BOT_USERNAME).'), [], 'telegram_not_configured');
        }
        $code = Str::lower(Str::random(32));
        $expires = now()->addMinutes((int) config('procurement.telegram.link_ttl_minutes', 15));

        TelegramAccount::query()->updateOrCreate(['user_id' => $user->id], [
            'link_token_hash' => hash('sha256', $code),
            'link_token_expires_at' => $expires,
        ]);

        return [
            'code' => $code,
            'deep_link' => 'https://t.me/'.$this->telegram->botUsername().'?start='.$code,
            'expires_at' => $expires->toIso8601ZuluString(),
        ];
    }

    public function unlink(User $user): void
    {
        $account = TelegramAccount::query()->where('user_id', $user->id)->first();
        if (! $account) {
            return;
        }
        $account->update(['chat_id' => null, 'username' => null, 'linked_at' => null, 'link_token_hash' => null, 'link_token_expires_at' => null]);
        $this->logger->log('telegram.unlinked', $user, ['causer' => $user]);
    }

    /**
     * Botga kelgan xabarni qayta ishlash. Faqat `/start <kod>` bog‘lashni bajaradi; boshqa buyruqlar
     * (jumladan, tasdiqlash) qabul qilinmaydi — bot faqat bildirishnoma yuboradi.
     *
     * @param  array<string, mixed>  $update
     */
    public function handleUpdate(array $update): void
    {
        $message = $update['message'] ?? null;
        if (! is_array($message) || ($message['chat']['type'] ?? null) !== 'private') {
            return;
        }
        $chatId = (string) ($message['chat']['id'] ?? '');
        $text = trim((string) ($message['text'] ?? ''));
        if ($chatId === '') {
            return;
        }

        if (preg_match('/^\/start\s+([a-z0-9]{32})$/', $text, $m)) {
            $linked = $this->link($m[1], $chatId, $message['from']['username'] ?? null);
            $this->reply($chatId, $linked
                ? '✅ Hisobingiz procurament tizimiga bog‘landi. Endi bildirishnomalar shu chatga keladi.'
                : '⚠️ Kod noto‘g‘ri yoki muddati o‘tgan. Profil sahifasida yangi kod oling.');

            return;
        }

        $this->reply($chatId, 'Bu bot faqat procurament tizimi bildirishnomalarini yuboradi. Bog‘lash uchun tizimdagi profil sahifasidan havolani oching.');
    }

    private function link(string $code, string $chatId, ?string $username): bool
    {
        return DB::transaction(function () use ($code, $chatId, $username) {
            $account = TelegramAccount::query()
                ->where('link_token_hash', hash('sha256', $code))
                ->where('link_token_expires_at', '>', now())
                ->lockForUpdate()
                ->first();
            if (! $account) {
                return false;
            }
            // Bitta chat faqat bitta foydalanuvchiga bog‘lanadi
            TelegramAccount::query()->where('chat_id', $chatId)->whereKeyNot($account->id)
                ->update(['chat_id' => null, 'linked_at' => null]);
            $account->update([
                'chat_id' => $chatId,
                'username' => $username ? mb_substr((string) $username, 0, 100) : null,
                'linked_at' => now(),
                'is_active' => true,
                'link_token_hash' => null,
                'link_token_expires_at' => null,
            ]);
            $this->logger->log('telegram.linked', $account->user, ['causer' => $account->user, 'properties' => ['username' => $username]]);

            return true;
        });
    }

    private function reply(string $chatId, string $text): void
    {
        try {
            $this->telegram->sendMessage($chatId, e($text));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
