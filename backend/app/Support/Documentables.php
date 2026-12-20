<?php

namespace App\Support;

use App\Models\AnnualPlan;
use App\Models\ProcurementAssignment;
use App\Models\ProcurementStage;
use App\Models\PurchaseRequest;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Hujjat/izoh/timeline biriktiriladigan obyektlar ro‘yxati (URL segmenti → model).
 * Har bir modelning policy’sida view, attachFiles, comment, deleteAttachment bo‘lishi shart.
 */
final class Documentables
{
    /** @var array<string, class-string<Model>> */
    public const TYPES = [
        'annual-plans' => AnnualPlan::class,
        'purchase-requests' => PurchaseRequest::class,
        'procurement-assignments' => ProcurementAssignment::class,
        'procurement-stages' => ProcurementStage::class,
    ];

    public static function pattern(): string
    {
        return implode('|', array_keys(self::TYPES));
    }

    public static function resolve(string $type, int|string $id): Model
    {
        $class = self::TYPES[$type] ?? throw new NotFoundHttpException;

        return $class::query()->findOrFail($id);
    }
}
