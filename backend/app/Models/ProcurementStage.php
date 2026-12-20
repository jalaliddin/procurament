<?php

namespace App\Models;

use App\Enums\StageStatus;
use App\Models\Concerns\HasDocuments;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcurementStage extends Model
{
    use HasDocuments;

    protected $fillable = [
        'procurement_assignment_id', 'template_id', 'name', 'sort_order', 'status', 'started_at',
        'planned_end_date', 'actual_end_date', 'responsible_id', 'comment',
    ];

    protected function casts(): array
    {
        return [
            'status' => StageStatus::class,
            'started_at' => 'date',
            'planned_end_date' => 'date',
            'actual_end_date' => 'date',
            'sort_order' => 'integer',
            'procurement_assignment_id' => 'integer',
            'responsible_id' => 'integer',
        ];
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(ProcurementAssignment::class, 'procurement_assignment_id');
    }

    /** Hujjat/izohlar so‘rovning umumiy timeline’ida ko‘rinadi. */
    public function timelineRoot(): PurchaseRequest
    {
        return $this->assignment->request;
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id')->withTrashed();
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ProcurementStageLog::class)->orderByDesc('id');
    }

    /** Kechikish kunlari (Asia/Tashkent bo‘yicha bugungi sana). 0 — kechikmagan. */
    public function delayDays(?CarbonImmutable $today = null): int
    {
        if (! $this->planned_end_date || $this->status === StageStatus::Skipped) {
            return 0;
        }
        $today ??= CarbonImmutable::now(config('app.display_timezone'))->startOfDay();
        $planned = CarbonImmutable::parse($this->planned_end_date->toDateString())->startOfDay();
        $end = $this->actual_end_date
            ? CarbonImmutable::parse($this->actual_end_date->toDateString())->startOfDay()
            : CarbonImmutable::parse($today->toDateString())->startOfDay();

        return max(0, (int) $planned->diffInDays($end, false));
    }

    public function isOverdue(): bool
    {
        return $this->delayDays() > 0;
    }
}
