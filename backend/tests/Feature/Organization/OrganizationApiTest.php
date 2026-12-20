<?php

namespace Tests\Feature\Organization;

use Tests\TestCase;

class OrganizationApiTest extends TestCase
{
    public function test_admin_can_create_update_and_delete_organization(): void
    {
        $admin = $this->userWithRole('super_admin');
        $parent = $admin->organization;

        $id = $this->actingAs($admin)->postJson('/api/v1/organizations', [
            'parent_id' => $parent->id, 'name' => 'Yangi filial', 'code' => 'NEW-1', 'type' => 'subsidiary',
        ])->assertCreated()->assertJsonPath('data.name', 'Yangi filial')->json('data.id');

        $this->actingAs($admin)->putJson("/api/v1/organizations/{$id}", [
            'parent_id' => $parent->id, 'name' => 'Yangi filial (o‘zgargan)', 'code' => 'NEW-1', 'type' => 'subsidiary',
        ])->assertOk()->assertJsonPath('data.name', 'Yangi filial (o‘zgargan)');

        $this->actingAs($admin)->deleteJson("/api/v1/organizations/{$id}")->assertOk();
        $this->assertSoftDeleted('organizations', ['id' => $id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'organization.created']);
    }

    public function test_organization_cannot_become_child_of_its_descendant(): void
    {
        $admin = $this->userWithRole('super_admin');
        $a = $this->organization();
        $b = $this->organization(['parent_id' => $a->id]);

        $this->actingAs($admin)->putJson("/api/v1/organizations/{$a->id}", [
            'parent_id' => $b->id, 'name' => $a->name, 'code' => $a->code, 'type' => 'subsidiary',
        ])->assertStatus(422)->assertJsonValidationErrors('parent_id');
    }

    public function test_code_must_be_unique(): void
    {
        $admin = $this->userWithRole('super_admin');
        $existing = $this->organization(['code' => 'DUP']);

        $this->actingAs($admin)->postJson('/api/v1/organizations', [
            'parent_id' => $existing->id, 'name' => 'X', 'code' => 'DUP', 'type' => 'subsidiary',
        ])->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_organization_with_departments_cannot_be_deleted(): void
    {
        $admin = $this->userWithRole('super_admin');
        $org = $this->organization();
        $this->department($org);

        $this->actingAs($admin)->deleteJson("/api/v1/organizations/{$org->id}")
            ->assertStatus(422)->assertJsonPath('code', 'business_rule');
    }

    public function test_user_without_permission_cannot_manage_organizations(): void
    {
        $staff = $this->userWithRole('department_staff');

        $this->actingAs($staff)->getJson('/api/v1/organizations')->assertForbidden();
        $this->actingAs($staff)->postJson('/api/v1/organizations', ['name' => 'X', 'code' => 'X', 'type' => 'head'])->assertForbidden();
    }

    public function test_list_is_limited_to_user_scope_and_idor_is_blocked(): void
    {
        $own = $this->organization();
        $foreign = $this->organization();
        $viewer = $this->userWithRole('management', ['organization_id' => $own->id]);

        $ids = collect($this->actingAs($viewer)->getJson('/api/v1/organizations')->assertOk()->json('data'))->pluck('id');

        $this->assertTrue($ids->contains($own->id));
        $this->assertFalse($ids->contains($foreign->id));
        $this->actingAs($viewer)->getJson("/api/v1/organizations/{$foreign->id}")->assertForbidden();
    }

    public function test_department_crud_and_scope(): void
    {
        $admin = $this->userWithRole('super_admin');
        $org = $this->organization();

        $id = $this->actingAs($admin)->postJson('/api/v1/departments', [
            'organization_id' => $org->id, 'name' => 'AT bo‘limi', 'code' => 'AT',
        ])->assertCreated()->json('data.id');

        // Bir tashkilotda kod takrorlanmasin, boshqasida mumkin
        $this->actingAs($admin)->postJson('/api/v1/departments', ['organization_id' => $org->id, 'name' => 'AT2', 'code' => 'AT'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
        $other = $this->organization();
        $this->actingAs($admin)->postJson('/api/v1/departments', ['organization_id' => $other->id, 'name' => 'AT', 'code' => 'AT'])
            ->assertCreated();

        $viewer = $this->userWithRole('management', ['organization_id' => $other->id]);
        $this->actingAs($viewer)->getJson("/api/v1/departments/{$id}")->assertForbidden();
    }

    public function test_lookups_return_scoped_reference_data(): void
    {
        $own = $this->organization();
        $foreign = $this->organization();
        $user = $this->userWithRole('department_staff', ['organization_id' => $own->id]);

        $response = $this->actingAs($user)->getJson('/api/v1/lookups')->assertOk();
        $orgIds = collect($response->json('data.organizations'))->pluck('id');

        $this->assertTrue($orgIds->contains($own->id));
        $this->assertFalse($orgIds->contains($foreign->id));
        $this->assertCount(13, $response->json('data.request_statuses'));
    }
}
