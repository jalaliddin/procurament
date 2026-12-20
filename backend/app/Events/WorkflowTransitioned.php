<?php

namespace App\Events;

use App\Models\User;
use App\Models\WorkflowTransition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

/** Tranzaksiya muvaffaqiyatli yakunlangandan keyin chiqariladi (bildirishnomalar uchun). */
class WorkflowTransitioned
{
    use Dispatchable;

    public function __construct(
        public readonly Model $subject,
        public readonly string $entity,
        public readonly string $fromStatus,
        public readonly WorkflowTransition $transition,
        public readonly User $actor,
        public readonly ?string $comment,
    ) {}
}
