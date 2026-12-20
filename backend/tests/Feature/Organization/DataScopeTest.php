<?php

namespace Tests\Feature\Organization;

use App\Services\Access\DataScope;
use Tests\TestCase;

class DataScopeTest extends TestCase
{
    public function test_user_sees_only_own_organization_by_default(): void
    {
        $hq = $this->organization(['type' => 'head']);
        $child = $this->organization(['parent_id' => $hq->id]);
        $other = $this->organization();
        $user = $this->userWithRole('management', ['organization_id' => $hq->id]);

        $ids = app(DataScope::class)->organizationIds($user);

        $this->assertSame([$hq->id], $ids);
        $this->assertNotContains($child->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_include_descendants_expands_to_whole_subtree(): void
    {
        $hq = $this->organization(['type' => 'head']);
        $child = $this->organization(['parent_id' => $hq->id]);
        $grandChild = $this->organization(['parent_id' => $child->id]);
        $other = $this->organization();
        $user = $this->userWithRole('management', ['organization_id' => $hq->id, 'include_descendants' => true]);

        $ids = app(DataScope::class)->organizationIds($user);

        $this->assertEqualsCanonicalizing([$hq->id, $child->id, $grandChild->id], $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_extra_organizations_are_added(): void
    {
        $own = $this->organization();
        $extra = $this->organization();
        $extraChild = $this->organization(['parent_id' => $extra->id]);
        $user = $this->userWithRole('procurement_officer', ['organization_id' => $own->id]);
        $user->extraOrganizations()->attach($extra->id, ['include_descendants' => true]);

        $ids = app(DataScope::class)->organizationIds($user->fresh());

        $this->assertEqualsCanonicalizing([$own->id, $extra->id, $extraChild->id], $ids);
    }

    public function test_scope_all_permission_means_no_restriction(): void
    {
        $user = $this->userWithRole('auditor');

        $this->assertNull(app(DataScope::class)->organizationIds($user));
        $this->assertNull(app(DataScope::class)->departmentRestriction($user));
    }

    public function test_department_restriction_depends_on_scope_organization_permission(): void
    {
        $org = $this->organization();
        $dept = $this->department($org);
        $head = $this->userWithRole('department_head', ['organization_id' => $org->id, 'department_id' => $dept->id]);
        $officer = $this->userWithRole('procurement_officer', ['organization_id' => $org->id, 'department_id' => $dept->id]);

        $this->assertSame($dept->id, app(DataScope::class)->departmentRestriction($head));
        $this->assertNull(app(DataScope::class)->departmentRestriction($officer));
    }
}
