<?php

namespace App\Models;

use App\Enums\AnnualPlanStatus;
use App\Models\Concerns\HasDocuments;
use App\Services\Access\DataScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class AnnualPlan extends Model
{
    use HasDocuments, HasFactory, SoftDeletes;

    protected $fillable = [
        'organization_id', 'department_id', 'year', 'title', 'status', 'version', 'currency',
        'total_amount', 'approved_total_amount', 'submitted_at', 'approved_at', 'approved_by', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => AnnualPlanStatus::class,
            'year' => 'integer',
            'version' => 'integer',
            'total_amount' => 'decimal:2',
            'approved_total_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'organization_id' => 'integer',
            'department_id' => 'integer',
            'created_by' => 'integer',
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

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    public function items(): HasMany
    {
        return $this->hasMany(AnnualPlanItem::class)->orderBy('line_no')->orderBy('id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(AnnualPlanVersion::class)->orderByDesc('version');
    }

    public function approvals(): MorphMany
    {
        return $this->morphMany(Approval::class, 'approvable');
    }

    public function isEditable(): bool
    {
        return $this->status->isEditable();
    }

    /** So‘rov yaratish mumkinmi: kamida bir marta tasdiqlangan va yopilmagan. */
    public function isUsableForRequests(): bool
    {
        return $this->version > 0 && $this->status !== AnnualPlanStatus::Closed;
    }

    public function scopeVisibleTo($query, User $user)
    {
        return app(DataScope::class)->apply($query, $user, 'annual_plans.organization_id', 'annual_plans.department_id', 'annual_plans.created_by');
    }
}
