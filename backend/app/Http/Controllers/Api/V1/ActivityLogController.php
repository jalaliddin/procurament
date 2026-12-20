<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use App\Services\Access\DataScope;
use App\Support\ListQuery;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Lang;

/**
 * Audit jurnali — faqat o‘qish (yozuvlar o‘zgarmas). scope.all bo‘lmagan foydalanuvchi
 * faqat o‘z ko‘rish doirasidagi tashkilot xodimlari bajargan amallarni ko‘radi.
 */
class ActivityLogController extends Controller
{
    public function __construct(private readonly DataScope $scope) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $orgIds = $this->scope->organizationIds($request->user());
        $query = ActivityLog::query()->with('causer:id,name')
            ->when($orgIds !== null, fn ($q) => $q->whereHas('causer', fn ($c) => $c->whereIn('organization_id', $orgIds ?: [0])));

        // Qidiruv: amal kodi, izoh, foydalanuvchi va amalning o‘zbekcha nomi bo‘yicha
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $term = '%'.addcslashes(mb_substr($search, 0, 100), '%_\\').'%';
            $actions = $this->matchingActions($search);
            $query->where(fn ($q) => $q->where('action', 'like', $term)
                ->orWhere('comment', 'like', $term)
                ->orWhereHas('causer', fn ($c) => $c->where('name', 'like', $term))
                ->when($actions, fn ($w) => $w->orWhereIn('action', $actions)));
        }

        return ActivityLogResource::collection(ListQuery::paginate($query, $request, [
            'filters' => [
                'action' => fn ($q, $v) => str_contains((string) $v, '.') ? $q->where('action', $v) : $q->where('action', 'like', addcslashes((string) $v, '%_\\').'.%'),
                'causer_id' => 'exact',
                'subject_type' => fn ($q, $v) => array_key_exists((string) $v, Relation::morphMap()) ? $q->where(fn ($w) => $w->where('subject_type', $v)->orWhere('context_type', $v)) : $q->whereRaw('1 = 0'),
                'subject_id' => fn ($q, $v) => $q->where(fn ($w) => $w->where('subject_id', (int) $v)->orWhere('context_id', (int) $v)),
                'date_from' => ListQuery::localDateFrom('created_at'),
                'date_to' => ListQuery::localDateTo('created_at'),
            ],
            'sorts' => ['id', 'created_at', 'action'],
            'default_sort' => '-id',
        ]));
    }

    /** @return array<int, string> nomida qidiruv so‘zi bor amal kodlari (apostrof turlari farqlanmaydi) */
    private function matchingActions(string $search): array
    {
        $normalize = fn (string $v) => mb_strtolower(str_replace(['‘', '’', 'ʻ', 'ʼ', "'", '`'], '', $v));
        $needle = $normalize($search);
        $result = [];
        foreach ((array) Lang::get('activity') as $group => $actions) {
            foreach (is_array($actions) ? $actions : [] as $action => $label) {
                if (is_string($label) && str_contains($normalize($label), $needle)) {
                    $result[] = "{$group}.{$action}";
                }
            }
        }

        return $result;
    }

    /** Filtr uchun amallar ro‘yxati (guruh bo‘yicha). */
    public function actions(): JsonResponse
    {
        $groups = [];
        foreach ((array) Lang::get('activity') as $group => $actions) {
            if (! is_array($actions)) {
                continue;
            }
            $groups[] = [
                'group' => $group,
                'actions' => collect($actions)->map(fn ($label, $action) => ['value' => "{$group}.{$action}", 'label' => $label])->values(),
            ];
        }

        return response()->json(['data' => $groups]);
    }
}
