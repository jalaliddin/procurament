<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Enums\StageStatus;
use App\Models\Concerns\HasDocuments;
use App\Services\Access\DataScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProcurementAssignment extends Model
{
    use HasDocuments;

    protected $fillable = [
        'number', 'purchase_request_id', 'ssc_organization_id', 'status', 'letter_number', 'letter_date', 'due_date',
        'responsible_id', 'accepted_by', 'accepted_at', 'completed_at', 'total_amount', 'currency', 'comment',
    ];

    protected function casts(): array
    {
        return [
            'status' => AssignmentStatus::class,
            'letter_date' => 'date',
            'due_date' => 'date',
            'accepted_at' => 'datetime',
            'completed_at' => 'datetime',
            'total_amount' => 'decimal:2',
            'purchase_request_id' => 'integer',
            'ssc_organization_id' => 'integer',
            'responsible_id' => 'integer',
        ];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(PurchaseRequest::class, 'purchase_request_id')->withTrashed();
    }

    public function sscOrganization(): BelongsTo
    {
        return $this->belongsTo(Organization::class, 'ssc_organization_id')->withTrashed();
    }

    public function responsible(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_id')->withTrashed();
    }

    public function acceptor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by')->withTrashed();
    }

    public function stages(): HasMany
    {
        return $this->hasMany(ProcurementStage::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Topshiriq muddatidan kechikish kunlari (Asia/Tashkent). Yakunlanganda — yakunlangan sana bo‘yicha,
     * bekor qilinganda — 0.
     */
    public function delayDays(?CarbonImmutable $today = null): int
    {
        if (! $this->due_date || $this->status === AssignmentStatus::Cancelled) {
            return 0;
        }
        $tz = config('app.display_timezone');
        $end = $this->completed_at
            ? CarbonImmutable::parse($this->completed_at)->setTimezone($tz)->startOfDay()
            : ($today ?? CarbonImmutable::now($tz))->startOfDay();
        $due = CarbonImmutable::parse($this->due_date->toDateString(), $tz)->startOfDay();

        return max(0, (int) $due->diffInDays(CarbonImmutable::parse($end->toDateString(), $tz), false));
    }

    /** Faol (yakunlanmagan/bekor qilinmagan) topshiriqlar. */
    public function scopeActive($query)
    {
        return $query->whereNotIn('procurement_assignments.status', [AssignmentStatus::Completed->value, AssignmentStatus::Cancelled->value]);
    }

    /**
     * Kechikkan: faol va topshiriq muddati yoki ochiq bosqichning reja sanasi o‘tib ketgan.
     * $today — Asia/Tashkent bo‘yicha Y-m-d.
     */
    public function scopeOverdue($query, string $today)
    {
        return $query->active()->where(fn ($q) => $q->where('procurement_assignments.due_date', '<', $today)
            ->orWhereHas('stages', fn ($s) => $s->whereNotIn('status', [StageStatus::Completed->value, StageStatus::Skipped->value])
                ->where('planned_end_date', '<', $today)));
    }

    /** Hujjat/izoh tarixi so‘rov timeline’ida ko‘rinadi. */
    public function timelineRoot(): PurchaseRequest
    {
        return $this->request;
    }

    /** SSC doirasidagi topshiriqlar yoki so‘rovni ko‘rish huquqi bo‘lganlar. */
    public function scopeVisibleTo($query, User $user)
    {
        $orgIds = app(DataScope::class)->organizationIds($user);
        if ($orgIds === null) {
            return $query;
        }

        return $query->where(function ($q) use ($user, $orgIds) {
            $q->whereIn('procurement_assignments.ssc_organization_id', $orgIds ?: [0])
                ->orWhereHas('request', fn ($r) => $r->visibleTo($user));
        });
    }
}
