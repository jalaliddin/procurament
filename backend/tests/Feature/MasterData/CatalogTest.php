<?php

namespace Tests\Feature\MasterData;

use App\Models\CatalogItem;
use App\Models\Category;
use App\Models\Unit;
use Tests\TestCase;

class CatalogTest extends TestCase
{
    private function refs(): array
    {
        $parent = Category::create(['name' => 'Kompyuter texnikasi', 'code' => 'IT']);
        $child = Category::create(['name' => 'Monobloklar', 'code' => 'IT-MB', 'parent_id' => $parent->id]);
        $unit = Unit::query()->where('code', 'PCS')->firstOrFail(); // standart birlik (migratsiya)

        return [$parent, $child, $unit];
    }

    public function test_catalog_manager_can_create_item_with_specifications(): void
    {
        [, $child, $unit] = $this->refs();
        $user = $this->userWithRole('procurement_officer');

        $response = $this->actingAs($user)->postJson('/api/v1/catalog-items', [
            'code' => 'MB-001', 'name' => 'Monoblok 24"', 'type' => 'goods', 'category_id' => $child->id, 'unit_id' => $unit->id,
            'specifications' => [['name' => 'Protsessor', 'value' => 'Intel Core i5'], ['name' => 'RAM', 'value' => '16 GB']],
        ])->assertCreated();

        $response->assertJsonPath('data.type_label', 'TMB')
            ->assertJsonPath('data.specifications.1.value', '16 GB')
            ->assertJsonPath('data.specifications_text', 'Protsessor: Intel Core i5; RAM: 16 GB');
        $this->assertDatabaseHas('activity_logs', ['action' => 'catalog_item.created']);
    }

    public function test_new_records_are_active_by_default(): void
    {
        $user = $this->userWithRole('procurement_officer');

        $this->actingAs($user)->postJson('/api/v1/units', ['name' => 'Dona', 'short_name' => 'dona', 'code' => '796'])
            ->assertCreated()->assertJsonPath('data.is_active', true);
        $this->actingAs($user)->postJson('/api/v1/categories', ['name' => 'Mebel', 'code' => 'MEB'])
            ->assertCreated()->assertJsonPath('data.is_active', true);
    }

    public function test_validation_and_unique_code(): void
    {
        [, $child, $unit] = $this->refs();
        $user = $this->userWithRole('procurement_officer');
        CatalogItem::create(['code' => 'DUP', 'name' => 'A', 'type' => 'goods', 'category_id' => $child->id, 'unit_id' => $unit->id]);

        $this->actingAs($user)->postJson('/api/v1/catalog-items', ['code' => 'DUP', 'name' => '', 'type' => 'xyz', 'category_id' => 999999, 'unit_id' => $unit->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code', 'name', 'type', 'category_id']);
    }

    public function test_filter_by_parent_category_includes_subcategories(): void
    {
        [$parent, $child, $unit] = $this->refs();
        $other = Category::create(['name' => 'Mebel', 'code' => 'FUR']);
        CatalogItem::create(['name' => 'Monoblok', 'type' => 'goods', 'category_id' => $child->id, 'unit_id' => $unit->id]);
        CatalogItem::create(['name' => 'Stol', 'type' => 'goods', 'category_id' => $other->id, 'unit_id' => $unit->id]);
        $user = $this->userWithRole('department_staff');

        $names = collect($this->actingAs($user)->getJson('/api/v1/catalog-items?filter[category_id]='.$parent->id)->assertOk()->json('data'))->pluck('name');

        $this->assertEquals(['Monoblok'], $names->all());
    }

    public function test_view_only_user_cannot_modify_catalog(): void
    {
        [, $child, $unit] = $this->refs();
        $staff = $this->userWithRole('department_staff');

        $this->actingAs($staff)->getJson('/api/v1/catalog-items')->assertOk();
        $this->actingAs($staff)->postJson('/api/v1/catalog-items', ['name' => 'X', 'type' => 'goods', 'category_id' => $child->id, 'unit_id' => $unit->id])->assertForbidden();
        $this->actingAs($staff)->postJson('/api/v1/units', ['name' => 'kg', 'short_name' => 'kg', 'code' => 'KG'])->assertForbidden();
    }

    public function test_category_with_items_or_children_cannot_be_deleted_and_cycles_blocked(): void
    {
        [$parent, $child, $unit] = $this->refs();
        $admin = $this->userWithRole('super_admin');

        $this->actingAs($admin)->deleteJson("/api/v1/categories/{$parent->id}")->assertStatus(422);
        $this->actingAs($admin)->putJson("/api/v1/categories/{$parent->id}", ['name' => $parent->name, 'parent_id' => $child->id])
            ->assertStatus(422)->assertJsonValidationErrors('parent_id');
        $this->actingAs($admin)->deleteJson("/api/v1/categories/{$child->id}")->assertOk();
    }

    public function test_used_unit_cannot_be_deleted(): void
    {
        [, $child, $unit] = $this->refs();
        CatalogItem::create(['name' => 'A', 'type' => 'goods', 'category_id' => $child->id, 'unit_id' => $unit->id]);
        $admin = $this->userWithRole('super_admin');

        $this->actingAs($admin)->deleteJson("/api/v1/units/{$unit->id}")->assertStatus(422)->assertJsonPath('code', 'business_rule');
    }
}
