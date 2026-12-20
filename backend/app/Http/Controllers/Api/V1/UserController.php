<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\User\UserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Access\RoleGuard;
use App\Services\Audit\ActivityLogger;
use App\Support\ListQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger, private readonly RoleGuard $roleGuard) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);
        $query = User::query()->visibleTo($request->user())->with(['organization', 'department', 'roles']);

        return UserResource::collection(ListQuery::paginate($query, $request, [
            'search' => ['name', 'email', 'phone', 'position'],
            'filters' => [
                'organization_id' => 'exact',
                'department_id' => 'exact',
                'is_active' => 'bool',
                'role' => fn ($q, $v) => $q->whereHas('roles', fn ($r) => $r->where('name', $v)),
            ],
            'sorts' => ['name', 'email', 'last_login_at', 'created_at'],
            'default_sort' => 'name',
        ]));
    }

    public function store(UserRequest $request): UserResource
    {
        $data = $request->validated();
        $this->roleGuard->assertAssignable($request->user(), $data['roles']);

        $user = DB::transaction(function () use ($data) {
            $user = User::create(collect($data)->except(['roles', 'extra_organizations'])->all());
            $user->syncRoles($data['roles']);
            $this->syncExtraOrganizations($user, $data['extra_organizations'] ?? []);

            return $user;
        });
        $this->logger->log('user.created', $user, ['properties' => ['email' => $user->email, 'roles' => $data['roles']]]);

        return new UserResource($user->load(['organization', 'department', 'roles', 'extraOrganizations']));
    }

    public function show(User $user): UserResource
    {
        $this->authorize('view', $user);

        return new UserResource($user->load(['organization', 'department', 'roles', 'extraOrganizations']));
    }

    public function update(UserRequest $request, User $user): UserResource
    {
        $data = $request->validated();
        $currentRoles = $user->getRoleNames()->all();
        $added = array_values(array_diff($data['roles'], $currentRoles));
        $this->roleGuard->assertAssignable($request->user(), $added);
        if ($request->user()->id === $user->id && ($data['is_active'] ?? true) === false) {
            throw new BusinessRuleException(__('O‘zingizni bloklay olmaysiz.'));
        }

        DB::transaction(function () use ($user, $data) {
            $attributes = collect($data)->except(['roles', 'extra_organizations'])->all();
            if (empty($attributes['password'])) {
                unset($attributes['password']);
            }
            $user->update($attributes);
            $user->syncRoles($data['roles']);
            if (array_key_exists('extra_organizations', $data)) {
                $this->syncExtraOrganizations($user, $data['extra_organizations']);
            }
        });
        $this->logger->log('user.updated', $user, ['properties' => [
            'roles_before' => $currentRoles, 'roles_after' => $data['roles'], 'password_changed' => ! empty($data['password']),
        ]]);

        return new UserResource($user->fresh()->load(['organization', 'department', 'roles', 'extraOrganizations']));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorize('delete', $user);
        $user->update(['is_active' => false]);
        $user->delete();
        $this->logger->log('user.deleted', $user);

        return response()->json(['message' => __('Foydalanuvchi o‘chirildi')]);
    }

    private function syncExtraOrganizations(User $user, array $items): void
    {
        $sync = [];
        foreach ($items as $item) {
            if ((int) $item['id'] !== $user->organization_id) {
                $sync[(int) $item['id']] = ['include_descendants' => (bool) ($item['include_descendants'] ?? false)];
            }
        }
        $user->extraOrganizations()->sync($sync);
    }
}
