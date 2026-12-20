<?php

namespace App\Services\Notifications;

use App\Models\NotificationPreference;
use App\Models\User;
use App\Support\NotificationEvents;
use Illuminate\Support\Facades\DB;

/** Foydalanuvchi bildirishnoma sozlamalari. Yozuv bo‘lmasa — ikkala kanal ham yoqilgan. */
class NotificationPreferenceService
{
    /** @return array<int, array{event: string, label: string, via_database: bool, via_telegram: bool}> */
    public function forUser(User $user): array
    {
        $stored = NotificationPreference::query()->where('user_id', $user->id)->get()->keyBy('event');

        return collect(NotificationEvents::EVENTS)->map(fn ($meta, $event) => [
            'event' => $event,
            'label' => $meta['label'],
            'via_database' => (bool) ($stored[$event]->via_database ?? true),
            'via_telegram' => (bool) ($stored[$event]->via_telegram ?? true),
        ])->values()->all();
    }

    /** @param array<int, array{event: string, via_database: bool, via_telegram: bool}> $rows */
    public function save(User $user, array $rows): void
    {
        DB::transaction(function () use ($user, $rows) {
            foreach ($rows as $row) {
                NotificationPreference::query()->updateOrCreate(
                    ['user_id' => $user->id, 'event' => $row['event']],
                    ['via_database' => (bool) $row['via_database'], 'via_telegram' => (bool) $row['via_telegram']],
                );
            }
        });
    }

    /** @return array{database: bool, telegram: bool} */
    public function channels(User $user, string $event): array
    {
        $pref = $user->relationLoaded('notificationPreferences')
            ? $user->notificationPreferences->firstWhere('event', $event)
            : NotificationPreference::query()->where('user_id', $user->id)->where('event', $event)->first();

        return ['database' => (bool) ($pref->via_database ?? true), 'telegram' => (bool) ($pref->via_telegram ?? true)];
    }
}
