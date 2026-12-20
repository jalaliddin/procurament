<?php

namespace App\Support;

use App\Enums\AnnualPlanStatus;
use App\Enums\AssignmentStatus;
use App\Enums\StageStatus;
use App\Models\RequestStatus;

/** Audit/timeline yozuvlaridagi status kodlarini o‘qiladigan nomga aylantiradi. */
final class StatusLabels
{
    public static function label(?string $entity, ?string $status): ?string
    {
        if ($status === null) {
            return null;
        }

        return match ($entity) {
            'annual_plan' => AnnualPlanStatus::tryFrom($status)?->label(),
            'purchase_request' => RequestStatus::map()[$status]['name'] ?? null,
            'procurement_assignment' => AssignmentStatus::tryFrom($status)?->label(),
            'procurement_stage' => StageStatus::tryFrom($status)?->label(),
            default => null,
        } ?? $status;
    }
}
