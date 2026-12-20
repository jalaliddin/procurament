<?php

namespace Tests\Feature\MasterData;

use App\Models\Role;
use App\Models\User;
use App\Services\SettingsService;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    public function test_admin_creates_user_with_roles_and_extra_scope(): void
    {
        $admin = $this->userWithRole('super_admin');
        $org = $this->organization();
        $dept = $this->department($org);
        $extra = $this->organization();

        $id = $this->actingAs($admin)->postJson('/api/v1/users', [
            'name' => 'Yangi xodim', 'email' => 'New@Test.uz', 'organization_id' => $org->id, 'department_id' => $dept->id,
            'password' => 'Secret123', 'roles' => ['department_staff'],
            'extra_organizations' => [['id' => $extra->id, 'include_descendants' => true]],
        ])->assertCreated()->assertJsonPath('data.email', 'new@test.uz')->json('data.id');

        $user = User::find($id);
        $this->assertTrue($user->hasRole('department_staff'));
        $this->assertTrue((bool) $user->extraOrganizations()->first()->pivot->include_descendants);
        $this->assertDatabaseHas('activity_logs', ['action' => 'user.created', 'subject_id' => $id]);
    }

    public function test_department_must_belong_to_selected_organization(): void
    {
        $admin = $this->userWithRole('super_admin');
        $org = $this->organization();
        $foreignDept = $this->department($this->organization());

        $this->actingAs($admin)->postJson('/api/v1/users', [
            'name' => 'X', 'email' => 'x@test.uz', 'organization_id' => $org->id, 'department_id' => $foreignDept->id,
            'password' => 'Secret123', 'roles' => ['department_staff'],
        ])->assertStatus(422)->assertJsonValidationErrors('department_id');
    }

    public function test_manager_cannot_grant_roles_with_permissions_they_lack(): void
    {
        $org = $this->organization();
        // Faqat users.manage huquqiga ega cheklangan admin
        $limited = Role::create(['name' => 'hr_admin', 'label' => 'HR', 'guard_name' => 'web']);
        $limited->syncPermissions(['users.view', 'users.manage', 'dashboard.view']);
        $actor = $this->userWithRole('hr_admin', ['organization_id' => $org->id]);

        $this->actingAs($actor)->postJson('/api/v1/users', [
            'name' => 'X', 'email' => 'x@test.uz', 'organization_id' => $org->id, 'password' => 'Secret123', 'roles' => ['super_admin'],
        ])->assertStatus(422)->assertJsonPath('code', 'business_rule');
        $this->assertDatabaseMissing('users', ['email' => 'x@test.uz']);
    }

    public function test_cannot_create_user_in_organization_outside_scope(): void
    {
        $own = $this->organization();
        $foreign = $this->organization();
        $role = Role::create(['name' => 'local_admin', 'label' => 'Local', 'guard_name' => 'web']);
        $role->syncPermissions(['users.view', 'users.manage', 'dashboard.view']);
        $actor = $this->userWithRole('local_admin', ['organization_id' => $own->id]);

        $this->actingAs($actor)->postJson('/api/v1/users', [
            'name' => 'X', 'email' => 'x@test.uz', 'organization_id' => $foreign->id, 'password' => 'Secret123', 'roles' => ['local_admin'],
        ])->assertStatus(422)->assertJsonValidationErrors('organization_id');

        $foreignUser = User::factory()->create(['organization_id' => $foreign->id]);
        $this->actingAs($actor)->getJson("/api/v1/users/{$foreignUser->id}")->assertForbidden();
        $ids = collect($this->actingAs($actor)->getJson('/api/v1/users')->json('data'))->pluck('id');
        $this->assertFalse($ids->contains($foreignUser->id));
    }

    public function test_admin_cannot_block_or_delete_self(): void
    {
        $admin = $this->userWithRole('super_admin');

        $this->actingAs($admin)->putJson("/api/v1/users/{$admin->id}", [
            'name' => $admin->name, 'email' => $admin->email, 'organization_id' => $admin->organization_id, 'is_active' => false, 'roles' => ['super_admin'],
        ])->assertStatus(422);
        $this->actingAs($admin)->deleteJson("/api/v1/users/{$admin->id}")->assertForbidden();
    }

    public function test_update_without_password_keeps_old_password(): void
    {
        $admin = $this->userWithRole('super_admin');
        $user = $this->userWithRole('department_staff');

        $this->actingAs($admin)->putJson("/api/v1/users/{$user->id}", [
            'name' => 'Yangi ism', 'email' => $user->email, 'organization_id' => $user->organization_id, 'roles' => ['department_head'],
        ])->assertOk()->assertJsonPath('data.roles.0.name', 'department_head');

        $this->assertTrue(\Hash::check('Secret123', $user->fresh()->password));
    }

    public function test_role_permissions_update_and_super_admin_protection(): void
    {
        $admin = $this->userWithRole('super_admin');
        $role = Role::findByName('auditor', 'web');

        $this->actingAs($admin)->putJson("/api/v1/roles/{$role->id}", ['label' => 'Auditor', 'permissions' => ['dashboard.view', 'reports.view']])
            ->assertOk()->assertJsonPath('data.permissions', ['dashboard.view', 'reports.view']);

        $super = Role::findByName('super_admin', 'web');
        $this->actingAs($admin)->putJson("/api/v1/roles/{$super->id}", ['label' => 'X', 'permissions' => []])->assertStatus(422);
        $this->actingAs($admin)->deleteJson("/api/v1/roles/{$role->id}")->assertStatus(422);

        $groups = $this->actingAs($admin)->getJson('/api/v1/permissions')->assertOk()->json('data');
        $this->assertGreaterThan(5, count($groups));
    }

    public function test_roles_index_returns_user_counts(): void
    {
        $admin = $this->userWithRole('super_admin');
        $this->userWithRole('auditor');
        $this->userWithRole('auditor');

        $roles = collect($this->actingAs($admin)->getJson('/api/v1/roles')->assertOk()->json('data'))->keyBy('name');

        $this->assertSame(2, $roles['auditor']['users_count']);
        $this->assertSame(1, $roles['super_admin']['users_count']);
        $this->assertContains('dashboard.view', $roles['auditor']['permissions']);
    }

    public function test_settings_can_be_updated_by_admin_only(): void
    {
        $admin = $this->userWithRole('super_admin');
        $staff = $this->userWithRole('department_staff');

        $this->actingAs($staff)->getJson('/api/v1/settings')->assertForbidden();
        $this->actingAs($admin)->putJson('/api/v1/settings', ['company.name' => 'Test korxona', 'director.name' => 'Rahbarov R.R.', 'procurement.assignment_due_days' => 45])
            ->assertOk();
        $this->assertSame('Test korxona', app(SettingsService::class)->get('company.name'));
        $this->actingAs($admin)->putJson('/api/v1/settings', ['procurement.assignment_due_days' => 0])->assertStatus(422);
    }
}
