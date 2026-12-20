<?php

namespace App\Services\Audit;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Audit va timeline yozuvlari. Yozuvlar faqat qo‘shiladi — o‘zgartirilmaydi va o‘chirilmaydi.
 */
class ActivityLogger
{
    /**
     * @param  array{context?: ?Model, old_status?: ?string, new_status?: ?string, comment?: ?string, properties?: array, causer?: ?User}  $options
     */
    public function log(string $action, ?Model $subject = null, array $options = []): ActivityLog
    {
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();
        $causer = array_key_exists('causer', $options) ? $options['causer'] : Auth::user();
        $context = $options['context'] ?? $subject;

        return ActivityLog::create([
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'context_type' => $context?->getMorphClass(),
            'context_id' => $context?->getKey(),
            'causer_id' => $causer?->getKey(),
            'action' => $action,
            'old_status' => $options['old_status'] ?? null,
            'new_status' => $options['new_status'] ?? null,
            'comment' => $options['comment'] ?? null,
            'properties' => $options['properties'] ?? null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 500) : null,
        ]);
    }
}
