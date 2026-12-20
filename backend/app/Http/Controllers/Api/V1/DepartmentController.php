<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\DepartmentRequest;
use App\Http\Resources\DepartmentResource;
use App\Models\AnnualPlan;
use App\Models\Department;
use App\Services\Audit\ActivityLogger;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DepartmentController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Department::class);
        $query = Department::query()->visibleTo($request->user())->with('organization')->withCount('users');

        return DepartmentResource::collection(ListQuery::paginate($query, $request, [
            'search' => ['name', 'code', 'organization.name'],
            'filters' => ['organization_id' => 'exact', 'is_active' => 'bool'],
            'sorts' => ['name', 'code', 'created_at'],
            'default_sort' => 'name',
        ]));
    }

    public function store(DepartmentRequest $request): DepartmentResource
    {
        $this->authorize('create', Department::class);
        $department = Department::create($request->validated());
        $this->logger->log('department.created', $department, ['properties' => $request->validated()]);

        return new DepartmentResource($department->load('organization'));
    }

    public function show(Department $department): DepartmentResource
    {
        $this->authorize('view', $department);

        return new DepartmentResource($department->load('organization')->loadCount('users'));
    }

    public function update(DepartmentRequest $request, Department $department): DepartmentResource
    {
        $this->authorize('update', $department);
        if ((int) $request->input('organization_id') !== $department->organization_id
            && ($department->users()->exists() || AnnualPlan::where('department_id', $department->id)->exists())) {
            throw new BusinessRuleException(__('Foydalanuvchi yoki talabnomasi bor bo‘limni boshqa tashkilotga o‘tkazib bo‘lmaydi.'));
        }
        $department->update($request->validated());
        $this->logger->log('department.updated', $department, ['properties' => $request->validated()]);

        return new DepartmentResource($department->load('organization'));
    }

    public function destroy(Department $department): JsonResponse
    {
        $this->authorize('delete', $department);
        if ($department->users()->exists() || AnnualPlan::where('department_id', $department->id)->exists()) {
            throw new BusinessRuleException(__('Bo‘limda foydalanuvchi yoki talabnoma bor. Uni nofaol qilishingiz mumkin.'));
        }
        $department->delete();
        $this->logger->log('department.deleted', $department);

        return response()->json(['message' => __('Bo‘lim o‘chirildi')]);
    }
}
