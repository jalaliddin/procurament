<?php

namespace App\Models;

use App\Enums\PurchaseRequestStatus;
use App\Models\Concerns\HasDocuments;
use App\Services\Access\DataScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class PurchaseRequest extends Model
{
    use HasDocuments, HasFactory, SoftDeletes;

    protected $fillable = [
        'number', 'request_date', 'organization_id', 'department_id', 'requester_id', 'annual_plan_id', 'title',
        'justification', 'needed_by', 'status', 'currency', 'total_amount', 'purchase_amount', 'exceeds_limit',
        'limit_override_reason', 'submitted_at', 'completed_at', 'cancelled_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => PurchaseRequestStatus::class,
            'request_date' => 'date',
            'needed_by' => 'date',
            'total_amount' => 'decimal:2',
            'purchase_amount' => 'decimal:2',
            'exceeds_limit' => 'boolean',
            'submitted_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'organization_id' => 'integer',
            'department_id' => 'integer',
            'requester_id' => 'integer',
            'annual_plan_id' => 'integer',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class)->withTrashed();
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class)->withTrashed();
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id')->withTrashed();
    }

    public function annualPlan(): BelongsTo
    {
        return $this->belongsTo(AnnualPlan::class)->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseRequestItem::class)->orderBy('id');
    }

    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'approvable')->orderBy('id');
    }

    public function assignment(): HasOne
    {
        return $this->hasOne(ProcurementAssignment::class);
    }

    public function isEditable(): bool
    {
        return $this->status->isEditable();
    }

    /**
     * Ko‘rish doirasi: o‘z tashkiloti/bo‘limi yoki o‘zi yaratgan so‘rovlar,
     * SSC xodimlari uchun — o‘z SSC’siga yuborilgan topshiriqlar.
     */
    public function scopeVisibleTo($query, User $user)
    {
        $scope = app(DataScope::class);
        $orgIds = $scope->organizationIds($user);
        if ($orgIds === null) {
            return $query;
        }

        return $query->where(function ($q) use ($scope, $user, $orgIds) {
            $scope->apply($q, $user, 'purchase_requests.organization_id', 'purchase_requests.department_id', 'purchase_requests.requester_id');
            if ($user->can('procurement.view')) {
                $q->orWhereHas('assignment', fn ($a) => $a->whereIn('ssc_organization_id', $orgIds ?: [0]));
            }
        });
    }
}
