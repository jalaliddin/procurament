<?php

namespace App\Console\Commands;

use App\Enums\AssignmentStatus;
use App\Models\ProcurementAssignment;
use App\Services\Notifications\ProcurementNotifications;
use App\Services\Notifications\RecipientResolver;
use App\Services\SettingsService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * F5: har kuni 09:00 (Toshkent) — muddati yaqinlashgan (≤ deadline_warning_days) va o‘tib ketgan topshiriq
 * hamda bosqichlar bo‘yicha mas’ullarga bildirishnoma. Har bir holat (obyekt + sana) uchun bir marta.
 */
class CheckDeadlines extends Command
{
    protected $signature = 'procurement:check-deadlines';

    protected $description = 'Muddat yaqinlashgan va kechikkan xarid topshiriqlari/bosqichlari bo‘yicha bildirishnoma yuborish';

    public function handle(ProcurementNotifications $notifications, RecipientResolver $recipients, SettingsService $settings): int
    {
        $today = CarbonImmutable::now(config('app.display_timezone'))->startOfDay();
        $warn = (int) $settings->get('procurement.deadline_warning_days', 2);
        $sent = 0;

        $active = [AssignmentStatus::New->value, AssignmentStatus::Accepted->value, AssignmentStatus::InProgress->value];
        ProcurementAssignment::query()->whereIn('status', $active)->with('stages')->chunkById(100, function ($assignments) use ($notifications, $recipients, $today, $warn, &$sent) {
            foreach ($assignments as $assignment) {
                $owners = $assignment->responsible_id
                    ? [$assignment->responsible_id]
                    : $recipients->withPermission('procurement.accept', $assignment->ssc_organization_id)->pluck('id')->all();

                if ($assignment->due_date) {
                    $sent += $this->check($notifications, $assignment, null, $assignment->due_date->toDateString(), $today, $warn, $owners);
                }
                foreach ($assignment->stages as $stage) {
                    if ($stage->status->isDone() || ! $stage->planned_end_date) {
                        continue;
                    }
                    $users = $stage->responsible_id ? array_unique([$stage->responsible_id, ...$owners]) : $owners;
                    $sent += $this->check($notifications, $assignment, $stage, $stage->planned_end_date->toDateString(), $today, $warn, $users);
                }
            }
        });

        $this->info("Yuborilgan bildirishnomalar: {$sent}");

        return self::SUCCESS;
    }

    private function check(ProcurementNotifications $notifications, ProcurementAssignment $assignment, $stage, string $date, CarbonImmutable $today, int $warn, array $users): int
    {
        $days = (int) $today->diffInDays(CarbonImmutable::parse($date, $today->getTimezone()), false);
        if ($days < 0) {
            $event = 'deadline.overdue';
        } elseif ($days <= $warn) {
            $event = 'deadline.approaching';
        } else {
            return 0;
        }

        $key = 'deadline:'.($stage ? 's'.$stage->id : 'a'.$assignment->id).':'.$event.':'.$date;
        if (! Cache::add($key, true, now()->addDays(120))) {
            return 0;
        }

        return $notifications->deadline($event, $assignment, $stage, abs($days), $users);
    }
}
