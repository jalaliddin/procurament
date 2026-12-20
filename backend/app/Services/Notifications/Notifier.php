<?php

namespace App\Services\Notifications;

use App\Models\User;
use App\Notifications\SystemNotification;
use App\Support\NotificationEvents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

/**
 * Bildirishnoma yuborish: amalni bajargan shaxsga yuborilmaydi, faqat obyektni ko‘ra oladiganlarga
 * (Gate `view`) yuboriladi — boshqa bo‘lim ma’lumoti bildirishnoma orqali ham sizib chiqmaydi.
 */
class Notifier
{
    /**
     * @param  iterable<User>  $recipients
     * @param  array<string, mixed>  $payload  title/body/number/link va boshqalar
     */
    public function send(string $event, iterable $recipients, array $payload, ?User $actor = null, ?Model $visibleSubject = null): int
    {
        if (! NotificationEvents::exists($event)) {
            Log::warning('Noma’lum bildirishnoma hodisasi', ['event' => $event]);

            return 0;
        }

        $users = Collection::make($recipients)
            ->filter(fn ($u) => $u instanceof User && $u->is_active)
            ->unique('id')
            ->reject(fn (User $u) => $actor && $u->id === $actor->id)
            ->filter(fn (User $u) => ! $visibleSubject || Gate::forUser($u)->allows('view', $visibleSubject))
            ->values();

        $payload = ['event' => $event, 'title' => $payload['title'] ?? NotificationEvents::title($event)] + $payload
            + ['actor' => $actor?->name];

        foreach ($users as $user) {
            try {
                $user->notify(new SystemNotification($event, $payload));
            } catch (\Throwable $e) {
                // Bildirishnoma xatosi biznes amalini buzmasligi kerak
                report($e);
            }
        }

        return $users->count();
    }
}
