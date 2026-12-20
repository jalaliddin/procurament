<?php

namespace App\Support;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Barcha list endpointlar uchun yagona pagination / search / filter / sort.
 *
 * config:
 *  - search:  ['name', 'code', 'category.name']        (LIKE, OR bilan)
 *  - filters: ['status' => 'in', 'is_active' => 'bool', 'year' => 'exact', 'x' => fn($q, $v) => ...]
 *  - sorts:   ['name', 'created_at', 'alias' => 'real_column']
 *  - default_sort: '-id'
 */
final class ListQuery
{
    public const MAX_PER_PAGE = 100;

    public static function paginate(Builder $query, Request $request, array $config = []): LengthAwarePaginator
    {
        self::apply($query, $request, $config);
        $perPage = min(max((int) $request->integer('per_page', 20), 1), self::MAX_PER_PAGE);

        return $query->paginate($perPage)->withQueryString();
    }

    public static function apply(Builder $query, Request $request, array $config = []): Builder
    {
        $search = trim((string) $request->query('search', ''));
        if ($search !== '' && ! empty($config['search'])) {
            $term = '%'.addcslashes(mb_substr($search, 0, 100), '%_\\').'%';
            $query->where(function ($q) use ($config, $term) {
                foreach ($config['search'] as $column) {
                    if (str_contains($column, '.')) {
                        [$relation, $field] = explode('.', $column, 2);
                        $q->orWhereHas($relation, fn ($r) => $r->where($field, 'like', $term));
                    } else {
                        $q->orWhere($q->getModel()->qualifyColumn($column), 'like', $term);
                    }
                }
            });
        }

        $filters = (array) $request->query('filter', []);
        foreach ($config['filters'] ?? [] as $key => $type) {
            if (! array_key_exists($key, $filters)) {
                continue;
            }
            $value = $filters[$key];
            if ($value === '' || $value === null || $value === []) {
                continue;
            }
            if (is_callable($type)) {
                $type($query, $value);

                continue;
            }
            $column = $query->getModel()->qualifyColumn($key);
            match ($type) {
                'in' => $query->whereIn($column, is_array($value) ? $value : explode(',', (string) $value)),
                'bool' => $query->where($column, filter_var($value, FILTER_VALIDATE_BOOLEAN)),
                'date_from' => $query->whereDate($column, '>=', $value),
                'date_to' => $query->whereDate($column, '<=', $value),
                default => $query->where($column, $value),
            };
        }

        $sort = (string) $request->query('sort', $config['default_sort'] ?? '-id');
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $field = ltrim($sort, '-');
        $allowed = $config['sorts'] ?? [];
        $map = [];
        foreach ($allowed as $alias => $column) {
            $map[is_int($alias) ? $column : $alias] = $column;
        }
        if (isset($map[$field])) {
            $column = $map[$field];
            $query->orderBy(str_contains($column, '.') || str_contains($column, '(') ? $column : $query->getModel()->qualifyColumn($column), $direction);
        } else {
            $default = $config['default_sort'] ?? '-id';
            $query->orderBy($query->getModel()->qualifyColumn(ltrim($default, '-')), str_starts_with($default, '-') ? 'desc' : 'asc');
        }
        // Barqaror tartib uchun
        $query->orderBy($query->getModel()->qualifyColumn($query->getModel()->getKeyName()), $direction);

        return $query;
    }

    /** Filtr: UI’dagi (Asia/Tashkent) sana boshidan — UTC’da saqlangan timestamp ustuni uchun. */
    public static function localDateFrom(string $column): callable
    {
        return function (Builder $query, $value) use ($column) {
            $start = Carbon::parse((string) $value, config('app.display_timezone'))->startOfDay()->utc();
            $query->where($column, '>=', $start);
        };
    }

    /** Filtr: UI’dagi sana oxirigacha (shu kun kiradi). */
    public static function localDateTo(string $column): callable
    {
        return function (Builder $query, $value) use ($column) {
            $end = Carbon::parse((string) $value, config('app.display_timezone'))->addDay()->startOfDay()->utc();
            $query->where($column, '<', $end);
        };
    }
}
