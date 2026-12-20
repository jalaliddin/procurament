<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use HasFactory, SoftDeletes;

    protected $attributes = ['is_active' => true];

    protected $fillable = ['parent_id', 'name', 'code', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'parent_id' => 'integer'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id')->withTrashed();
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function catalogItems(): HasMany
    {
        return $this->hasMany(CatalogItem::class);
    }

    /** @return array<int> o‘zi va subkategoriyalar */
    public static function withDescendantIds(int $id): array
    {
        $all = self::query()->pluck('parent_id', 'id')->all();
        $result = [$id];
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($all as $child => $parent) {
                if ($parent && in_array($parent, $result, true) && ! in_array($child, $result, true)) {
                    $result[] = $child;
                    $changed = true;
                }
            }
        }

        return $result;
    }
}
