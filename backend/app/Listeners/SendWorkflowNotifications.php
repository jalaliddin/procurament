<?php

namespace App\Listeners;

use App\Events\WorkflowTransitioned;
use App\Services\Notifications\ProcurementNotifications;

/** Workflow o‘tishidan keyin (commit’dan so‘ng) bildirishnomalar. */
class SendWorkflowNotifications
{
    public function __construct(private readonly ProcurementNotifications $notifications) {}

    public function handle(WorkflowTransitioned $event): void
    {
        try {
            $this->notifications->workflow($event);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
