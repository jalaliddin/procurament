<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class RequestStatus extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['code', 'name', 'color', 'sort_order', 'is_final'];

    protected function casts(): array
    {
        return ['is_final' => 'boolean', 'sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saved(fn () => Cache::forget('request_statuses.map'));
    }

    /** @return array<string, array{name: string, color: string}> */
    public static function map(): array
    {
        return Cache::remember('request_statuses.map', 600, fn () => self::query()->orderBy('sort_order')->get()
            ->mapWithKeys(fn ($s) => [$s->code => ['name' => $s->name, 'color' => $s->color, 'is_final' => $s->is_final]])->all());
    }
}
