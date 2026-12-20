<?php

namespace App\Models;

use App\Services\Access\DataScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Warehouse extends Model
{
    use HasFactory, SoftDeletes;

    protected $attributes = ['is_active' => true];

    protected $fillable = ['organization_id', 'name', 'code', 'address', 'manager_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'organization_id' => 'integer', 'manager_id' => 'integer'];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class)->withTrashed();
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_id')->withTrashed();
    }

    public function balances(): HasMany
    {
        return $this->hasMany(StockBalance::class);
    }

    public function scopeVisibleTo($query, User $user)
    {
        return app(DataScope::class)->apply($query, $user, 'warehouses.organization_id', null);
    }
}
