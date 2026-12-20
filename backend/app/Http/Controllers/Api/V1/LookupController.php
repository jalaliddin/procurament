<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\AnnualPlanStatus;
use App\Enums\AssignmentStatus;
use App\Enums\ExecutionMethod;
use App\Enums\ItemType;
use App\Enums\StageStatus;
use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\Category;
use App\Models\Department;
use App\Models\Organization;
use App\Models\RequestStatus;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Formalar uchun ma’lumotnomalar (foydalanuvchi scope’i ichida). */
class LookupController extends Controller
{
    public function __invoke(Request $request, SettingsService $settings): JsonResponse
    {
        $user = $request->user();
        $enum = fn (array $cases) => collect($cases)->map(fn ($c) => ['value' => $c->value, 'label' => $c->label()])->values();

        return response()->json(['data' => [
            'organizations' => Organization::query()->visibleTo($user)->where('is_active', true)->orderBy('name')
                ->get(['id', 'name', 'short_name', 'parent_id', 'type']),
            'departments' => Department::query()->visibleTo($user)->where('is_active', true)->orderBy('name')
                ->get(['id', 'name', 'organization_id']),
            // stock.lookup egalari rezerv uchun barcha faol omborlarni, qolganlar — o‘z scope’idagilarni ko‘radi
            'warehouses' => $user->can('stock.lookup') || $user->can('stock.view') || $user->can('warehouses.view')
                ? Warehouse::query()->where('is_active', true)
                    ->when(! $user->can('stock.lookup'), fn ($q) => $q->visibleTo($user))
                    ->orderBy('name')->get(['id', 'name', 'code', 'organization_id'])
                : [],
            'units' => Unit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'short_name', 'code']),
            'categories' => Category::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'parent_id', 'code']),
            'request_statuses' => collect(RequestStatus::map())->map(fn ($s, $code) => ['value' => $code] + $s)->values(),
            'annual_plan_statuses' => collect(AnnualPlanStatus::cases())->map(fn ($c) => ['value' => $c->value, 'label' => $c->label(), 'color' => $c->color()])->values(),
            'item_types' => $enum(ItemType::cases()),
            'execution_methods' => $enum(ExecutionMethod::cases()),
            'stock_movement_types' => $enum(StockMovementType::cases()),
            'assignment_statuses' => $enum(AssignmentStatus::cases()),
            'stage_statuses' => $enum(StageStatus::cases()),
            'organization_types' => collect(Organization::TYPES)->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'document_types' => collect(config('procurement.attachments.document_types'))->map(fn ($label, $value) => ['value' => $value, 'label' => $label, 'system' => in_array($value, config('procurement.attachments.system_types', []), true)])->values(),
            'approval_stages' => collect(Approval::STAGES)->map(fn ($label, $value) => compact('value', 'label'))->values(),
            'attachment_rules' => ['max_kb' => config('procurement.attachments.max_kb'), 'mimes' => config('procurement.attachments.mimes')],
            'company' => ['name' => $settings->get('company.name'), 'short_name' => $settings->get('company.short_name')],
            'currency' => config('procurement.currency'),
            'display_timezone' => config('app.display_timezone'),
            'telegram' => ['enabled' => $settings->telegramEnabled(), 'bot_username' => config('procurement.telegram.username')],
        ]]);
    }
}
