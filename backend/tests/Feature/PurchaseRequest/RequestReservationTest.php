<?php

namespace Tests\Feature\PurchaseRequest;

use App\Models\CatalogItem;
use App\Models\StockBalance;
use App\Models\StockReservation;
use App\Models\Unit;
use App\Models\Warehouse;
use App\Services\Stock\StockService;
use Tests\Concerns\PurchasingFixtures;
use Tests\TestCase;

class RequestReservationTest extends TestCase
{
    use PurchasingFixtures;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPurchasing();
        $this->warehouse = Warehouse::factory()->create(['organization_id' => $this->ssc->id, 'name' => 'Markaziy ombor']);
        $manager = $this->userWithRole('ssc_warehouse_manager', ['organization_id' => $this->ssc->id]);
        app(StockService::class)->receipt($this->warehouse, $this->laptop, '5', '1200000', $manager);
    }

    private function balance(): StockBalance
    {
        return StockBalance::query()->where('warehouse_id', $this->warehouse->id)->where('catalog_item_id', $this->laptop->id)->firstOrFail();
    }

    public function test_stock_check_and_reserve_reduce_purchase_quantity(): void
    {
        $plan = $this->approvedPlan([['10', '1500000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '4']]);
        $item = $request->items()->first();

        $this->actingAs($this->staff)->postJson("/api/v1/purchase-requests/{$request->id}/items/{$item->id}/stock-check")
            ->assertOk()->assertJsonPath('data.total_available', '5.000')->assertJsonPath('data.warehouses.0.warehouse', 'Markaziy ombor');
        $this->assertSame('5.000', (string) $item->fresh()->stock_available_quantity);

        $url = "/api/v1/purchase-requests/{$request->id}/items/{$item->id}/reserve";
        $this->actingAs($this->staff)->postJson($url, ['warehouse_id' => $this->warehouse->id, 'quantity' => '3', 'match_confirmed' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('match_confirmed');
        $this->actingAs($this->staff)->postJson($url, ['warehouse_id' => $this->warehouse->id, 'quantity' => '5', 'match_confirmed' => true])
            ->assertUnprocessable()->assertJsonValidationErrors('quantity'); // ehtiyoj 4 dan ortiq
        $this->actingAs($this->staff)->postJson($url, ['warehouse_id' => $this->warehouse->id, 'quantity' => '3', 'match_confirmed' => true])
            ->assertCreated()->assertJsonPath('data.status', 'active');

        $item->refresh();
        $this->assertSame('3.000', (string) $item->reserved_quantity);
        $this->assertSame('1.000', (string) $item->purchase_quantity);
        $this->assertTrue($item->stock_match_confirmed);
        $this->assertSame('1500000.00', (string) $request->fresh()->purchase_amount);
        $this->assertSame('6000000.00', (string) $request->fresh()->total_amount); // limit umumiy ehtiyoj bo‘yicha (C6)
        $this->assertSame('3.000', (string) $this->balance()->reserved_quantity);

        // Miqdorni rezervdan kamaytirib bo‘lmaydi
        $this->actingAs($this->staff)->putJson("/api/v1/purchase-requests/{$request->id}", [
            'items' => [['id' => $item->id, 'annual_plan_item_id' => $item->annual_plan_item_id, 'quantity' => '2']],
        ])->assertUnprocessable()->assertJsonValidationErrors('items.0.quantity');
    }

    public function test_reserve_is_limited_to_owner_scope_and_editable_status(): void
    {
        $plan = $this->approvedPlan();
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);
        $item = $request->items()->first();
        $url = "/api/v1/purchase-requests/{$request->id}/items/{$item->id}/reserve";
        $body = ['warehouse_id' => $this->warehouse->id, 'quantity' => '1', 'match_confirmed' => true];

        $this->actingAs($this->otherHead)->postJson($url, $body)->assertForbidden();
        $this->actingAs($this->procurement)->postJson($url, $body)->assertForbidden(); // stock.reserve yo‘q
        $this->act($this->staff, $request, 'submit')->assertOk();
        $this->actingAs($this->staff)->postJson($url, $body)->assertForbidden(); // endi tahrirlanmaydi
    }

    public function test_owner_releases_reservation_in_draft(): void
    {
        $plan = $this->approvedPlan();
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '2']]);
        $item = $request->items()->first();
        $this->actingAs($this->staff)->postJson("/api/v1/purchase-requests/{$request->id}/items/{$item->id}/reserve", [
            'warehouse_id' => $this->warehouse->id, 'quantity' => '2', 'match_confirmed' => true,
        ])->assertCreated();
        $reservation = StockReservation::query()->firstOrFail();

        $this->actingAs($this->otherHead)->postJson("/api/v1/stock-reservations/{$reservation->id}/release", ['comment' => 'x'])->assertForbidden();
        $this->actingAs($this->staff)->postJson("/api/v1/stock-reservations/{$reservation->id}/release", ['comment' => 'Kerak emas'])->assertOk()
            ->assertJsonPath('data.status', 'released');
        $this->assertSame('0.000', (string) $item->fresh()->reserved_quantity);
        $this->assertSame('2.000', (string) $item->fresh()->purchase_quantity);
        $this->assertSame('0.000', (string) $this->balance()->reserved_quantity);
    }

    public function test_reject_releases_active_reservations(): void
    {
        $plan = $this->approvedPlan();
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '3']]);
        $item = $request->items()->first();
        $this->actingAs($this->staff)->postJson("/api/v1/purchase-requests/{$request->id}/items/{$item->id}/reserve", [
            'warehouse_id' => $this->warehouse->id, 'quantity' => '3', 'match_confirmed' => true,
        ])->assertCreated();
        $this->act($this->staff, $request, 'submit')->assertOk();

        $this->act($this->head, $request, 'reject', ['comment' => 'Byudjet yo‘q'])->assertOk()->assertJsonPath('data.status', 'rejected');

        $this->assertSame('released', StockReservation::query()->value('status'));
        $this->assertSame('0.000', (string) $this->balance()->reserved_quantity);
        $this->assertSame('5.000', (string) $this->balance()->quantity);
        $this->assertSame('0.000', (string) $item->fresh()->reserved_quantity);
    }

    private function nonCatalogLine(): array
    {
        $plan = $this->approvedPlan([['20', '1000.00']]);
        $request = $this->makeRequest($plan, [[$this->planItem($plan), '20']]);
        $item = $request->items()->firstOrFail();
        $item->update(['catalog_item_id' => null, 'unit_id' => $this->unit->id]);

        return [$request, $item, "/api/v1/purchase-requests/{$request->id}/items/{$item->id}/reserve"];
    }

    private function receiveSimilar(array $attrs, string $qty = '15'): CatalogItem
    {
        $similar = CatalogItem::factory()->create($attrs + ['name' => 'O‘xshash TMB']);
        $manager = $this->userWithRole('ssc_warehouse_manager', ['organization_id' => $this->ssc->id]);
        app(StockService::class)->receipt($this->warehouse, $similar, $qty, '1000', $manager);

        return $similar;
    }

    public function test_reserve_similar_stock_item_for_non_catalog_line(): void
    {
        [, $item, $url] = $this->nonCatalogLine();
        $similar = $this->receiveSimilar(['unit_id' => $this->unit->id]);

        $this->actingAs($this->staff)->postJson($url, [
            'warehouse_id' => $this->warehouse->id, 'catalog_item_id' => $similar->id, 'quantity' => '10', 'match_confirmed' => true,
        ])->assertCreated()->assertJsonPath('data.status', 'active');

        $reservation = StockReservation::query()->where('purchase_request_item_id', $item->id)->firstOrFail();
        $this->assertSame($similar->id, $reservation->catalog_item_id);
        $item->refresh();
        $this->assertSame('10.000', (string) $item->reserved_quantity);
        $this->assertSame('10.000', (string) $item->purchase_quantity);
        $balance = StockBalance::query()->where('warehouse_id', $this->warehouse->id)->where('catalog_item_id', $similar->id)->firstOrFail();
        $this->assertSame('10.000', (string) $balance->reserved_quantity);
    }

    public function test_reserve_similar_rejects_different_unit(): void
    {
        [, , $url] = $this->nonCatalogLine();
        $similar = $this->receiveSimilar(['unit_id' => Unit::factory()->create()->id]);

        $this->actingAs($this->staff)->postJson($url, [
            'warehouse_id' => $this->warehouse->id, 'catalog_item_id' => $similar->id, 'quantity' => '10', 'match_confirmed' => true,
        ])->assertUnprocessable()->assertJsonPath('code', 'unit_mismatch');
    }

    public function test_non_catalog_line_without_chosen_stock_item_still_fails(): void
    {
        [, , $url] = $this->nonCatalogLine();

        $this->actingAs($this->staff)->postJson($url, [
            'warehouse_id' => $this->warehouse->id, 'quantity' => '10', 'match_confirmed' => true,
        ])->assertUnprocessable()->assertJsonPath('code', 'not_catalog_item');
    }
}
