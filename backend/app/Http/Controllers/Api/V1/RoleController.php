<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Access\RoleGuard;
use App\Services\Audit\ActivityLogger;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger, private readonly RoleGuard $guard) {}

    public function index(): JsonResponse
    {
        $this->authorize('roles.view');
        $roles = Role::query()->with('permissions:id,name')->withCount('users')->orderBy('id')->get();

        return response()->json(['data' => $roles->map(fn (Role $r) => $this->present($r))]);
    }

    public function permissions(): JsonResponse
    {
        $this->authorize('roles.view');
        $labels = Permissions::groupLabels();
        $groups = Permission::query()->orderBy('id')->get()->groupBy('group')
            ->map(fn ($items, $group) => [
                'group' => $group,
                'label' => $labels[$group] ?? $group,
                'permissions' => $items->map(fn ($p) => ['name' => $p->name, 'label' => $p->label ?? $p->name])->values(),
            ])->values();

        return response()->json(['data' => $groups]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('roles.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/', Rule::unique('roles', 'name')],
            'label' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')],
        ]);
        $this->guard->assertPermissionsGrantable($request->user(), $data['permissions'] ?? []);

        $role = DB::transaction(function () use ($data) {
            $role = Role::create(['name' => $data['name'], 'label' => $data['label'], 'description' => $data['description'] ?? null, 'guard_name' => 'web']);
            $role->syncPermissions($data['permissions'] ?? []);

            return $role;
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->logger->log('role.created', $role, ['properties' => $data]);

        return response()->json(['data' => $this->present($role->load('permissions')->loadCount('users'))], 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        $this->authorize('roles.manage');
        $data = $request->validate([
            'label' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::exists('permissions', 'name')],
        ]);
        if ($role->name === 'super_admin') {
            throw new BusinessRuleException(__('Super Admin roli ruxsatlari o‘zgartirilmaydi.'));
        }
        $before = $role->permissions->pluck('name')->all();
        $added = array_values(array_diff($data['permissions'] ?? [], $before));
        $this->guard->assertPermissionsGrantable($request->user(), $added);

        DB::transaction(function () use ($role, $data) {
            $role->update(['label' => $data['label'], 'description' => $data['description'] ?? null]);
            $role->syncPermissions($data['permissions'] ?? []);
        });
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->logger->log('role.updated', $role, ['properties' => ['before' => $before, 'after' => $data['permissions'] ?? []]]);

        return response()->json(['data' => $this->present($role->fresh()->load('permissions')->loadCount('users'))]);
    }

    public function destroy(Role $role): JsonResponse
    {
        $this->authorize('roles.manage');
        if ($role->is_system) {
            throw new BusinessRuleException(__('Tizim rolini o‘chirib bo‘lmaydi.'));
        }
        if ($role->users()->exists()) {
            throw new BusinessRuleException(__('Rol foydalanuvchilarga biriktirilgan. Avval ularning rolini o‘zgartiring.'));
        }
        $role->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->logger->log('role.deleted', $role);

        return response()->json(['message' => __('Rol o‘chirildi')]);
    }

    private function present(Role $role): array
    {
        return [
            'id' => $role->id,
            'name' => $role->name,
            'label' => $role->label ?? $role->name,
            'description' => $role->description,
            'is_system' => (bool) $role->is_system,
            'users_count' => $role->users_count ?? null,
            'permissions' => $role->permissions->pluck('name')->values(),
        ];
    }
}
