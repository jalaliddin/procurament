<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Organization\OrganizationRequest;
use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use App\Services\Audit\ActivityLogger;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrganizationController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', Organization::class);
        $query = Organization::query()->visibleTo($request->user())->with('parent')->withCount(['children', 'departments', 'users']);

        if ($request->boolean('all')) {
            return OrganizationResource::collection(ListQuery::apply($query, $request, ['default_sort' => 'name', 'search' => ['name', 'code']])->get());
        }

        return OrganizationResource::collection(ListQuery::paginate($query, $request, [
            'search' => ['name', 'short_name', 'code', 'tin'],
            'filters' => ['type' => 'in', 'is_active' => 'bool', 'parent_id' => 'exact'],
            'sorts' => ['name', 'code', 'type', 'created_at'],
            'default_sort' => 'name',
        ]));
    }

    public function store(OrganizationRequest $request): OrganizationResource
    {
        $this->authorize('create', Organization::class);
        $organization = Organization::create($request->validated());
        $this->logger->log('organization.created', $organization, ['properties' => $request->validated()]);

        return new OrganizationResource($organization->load('parent'));
    }

    public function show(Organization $organization): OrganizationResource
    {
        $this->authorize('view', $organization);

        return new OrganizationResource($organization->load('parent')->loadCount(['children', 'departments', 'users']));
    }

    public function update(OrganizationRequest $request, Organization $organization): OrganizationResource
    {
        $this->authorize('update', $organization);
        $before = $organization->only(array_keys($request->validated()));
        $organization->update($request->validated());
        $this->logger->log('organization.updated', $organization, ['properties' => ['before' => $before, 'after' => $organization->only(array_keys($request->validated()))]]);

        return new OrganizationResource($organization->load('parent'));
    }

    public function destroy(Organization $organization): JsonResponse
    {
        $this->authorize('delete', $organization);
        if ($organization->children()->exists() || $organization->departments()->exists() || $organization->users()->exists()) {
            throw new BusinessRuleException(__('Tashkilotda quyi tashkilot, bo‘lim yoki foydalanuvchi bor. Avval ularni o‘tkazing yoki nofaol qiling.'));
        }
        $organization->delete();
        $this->logger->log('organization.deleted', $organization);

        return response()->json(['message' => __('Tashkilot o‘chirildi')]);
    }
}
