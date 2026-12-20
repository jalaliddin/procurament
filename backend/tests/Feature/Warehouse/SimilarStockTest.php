<?php

namespace Tests\Feature\Warehouse;

use App\Models\CatalogItem;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\StockBalance;
use App\Models\Warehouse;
use App\Services\Stock\StockService;
use Tests\Concerns\PurchasingFixtures;
use Tests\TestCase;

class SimilarStockTest extends TestCase
{
    use PurchasingFixtures;

    private Warehouse $warehouse;

    private PurchaseRequest $request;

    private PurchaseRequestItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPurchasing();

        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->ssc->id, 'name' => 'Markaziy ombor']);
        $inactive = Warehouse::factory()->create(['organization_id' => $this->ssc->id, 'name' => 'Eski ombor']);
        $manager = $this->userWithRole('ssc_warehouse_manager', ['organization_id' => $this->ssc->id]);
        $stock = app(StockService::class);

        $receive = function (Warehouse $warehouse, string $name, string $qty) use ($stock, $manager) {
            $catalog = CatalogItem::factory()->create(['unit_id' => $this->unit->id, 'name' => $name]);
            $stock->receipt($warehouse, $catalog, $qty, '1000', $manager);

            return $catalog;
        };
        $receive($this->warehouse, 'Тонер HP 1010 (100 гр)', '5');
        $receive($this->warehouse, 'Вал зарядный для HP LJ 1010', '15');
        $receive($this->warehouse, 'Анкерный болт М8х100', '50');
        $unavailable = $receive($this->warehouse, 'Тонер HP 1005 (65 гр)', '2');
        StockBalance::query()->where('catalog_item_id', $unavailable->id)->update(['reserved_quantity' => '2']);
        $receive($inactive, 'Тонер HP 1010 Original', '3');
        $inactive->update(['is_active' => false]);

        $plan = $this->approvedPlan([['10', '1000.00']]);
        $this->request = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);
        $this->item = $this->request->items()->firstOrFail();
        $this->item->update(['name' => 'Тонер', 'specifications' => 'Тонер НР 1010 (100 гр)', 'catalog_item_id' => null, 'unit_id' => $this->unit->id]);
    }

    private function url(): string
    {
        return "/api/v1/purchase-requests/{$this->request->id}/items/{$this->item->id}/similar-stock";
    }

    public function test_suggests_similar_stock_by_item_name(): void
    {
        $response = $this->actingAs($this->staff)->getJson($this->url())->assertOk()
            ->assertJsonPath('data.query', 'Тонер Тонер НР 1010 (100 гр)')
            ->assertJsonPath('data.results.0.name', 'Тонер HP 1010 (100 гр)')
            ->assertJsonPath('data.results.0.score', 100)
            ->assertJsonPath('data.results.0.available_quantity', '5.000')
            ->assertJsonPath('data.results.0.same_unit', true)
            ->assertJsonPath('data.results.0.warehouse', 'Markaziy ombor');

        $names = collect($response->json('data.results'))->pluck('name')->implode('|');
        $this->assertStringNotContainsString('болт', $names);
        $this->assertStringNotContainsString('1005', $names);
        $this->assertStringNotContainsString('Original', $names);
    }

    public function test_custom_query_and_exact_catalog_item_is_excluded(): void
    {
        $bolt = CatalogItem::query()->where('name', 'Анкерный болт М8х100')->firstOrFail();
        $this->item->update(['catalog_item_id' => $bolt->id]);

        $this->actingAs($this->staff)->getJson($this->url().'?q=болт')->assertOk()
            ->assertJsonPath('data.query', 'болт')->assertJsonPath('data.results', []);

        $this->item->update(['catalog_item_id' => null]);
        $response = $this->actingAs($this->staff)->getJson($this->url().'?q=болт')->assertOk();
        $this->assertSame(['Анкерный болт М8х100'], collect($response->json('data.results'))->pluck('name')->all());

        $this->item->update(['catalog_item_id' => $bolt->id]);
        $ids = collect($this->actingAs($this->staff)->getJson($this->url().'?q=Анкерный болт М8х100')->json('data.results'))->pluck('catalog_item_id');
        $this->assertNotContains($bolt->id, $ids->all());
    }

    public function test_requires_stock_permission_and_scope(): void
    {
        $this->actingAs($this->otherHead)->getJson($this->url())->assertForbidden();
        $this->actingAs($this->staff)->getJson($this->url().'?q='.urlencode('  ,, '))->assertOk()
            ->assertJsonPath('data.results', []);
    }

    public function test_query_string_is_validated(): void
    {
        $this->actingAs($this->staff)->getJson($this->url().'?q[]=x')->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->actingAs($this->staff)->getJson($this->url().'?q='.str_repeat('a', 256))->assertUnprocessable()->assertJsonValidationErrors('q');
    }
}
