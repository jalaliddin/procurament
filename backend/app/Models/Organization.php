<?php

namespace App\Models;

use App\Services\Access\DataScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    use HasFactory, SoftDeletes;

    public const TYPES = ['head' => 'Bosh tashkilot', 'subsidiary' => 'Quyi tashkilot', 'ssc' => 'Shared Service Center (SSC)'];

    protected $attributes = ['is_active' => true];

    protected $fillable = ['parent_id', 'name', 'short_name', 'code', 'type', 'tin', 'address', 'phone', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'parent_id' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => DataScope::flushTree());
        static::deleted(fn () => DataScope::flushTree());
        static::restored(fn () => DataScope::flushTree());
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function scopeVisibleTo($query, User $user)
    {
        $ids = app(DataScope::class)->organizationIds($user);

        return $ids === null ? $query : $query->whereIn('organizations.id', $ids ?: [0]);
    }
}
