<?php

namespace Tests\Feature\Warehouse;

use App\Exceptions\BusinessRuleException;
use App\Models\CatalogItem;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\StockService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesRequestItems;
use Tests\TestCase;

class StockServiceTest extends TestCase
{
    use CreatesRequestItems;

    private StockService $stock;

    private Warehouse $warehouse;

    private CatalogItem $item;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = app(StockService::class);
        $this->warehouse = Warehouse::factory()->create();
        $this->item = CatalogItem::factory()->create();
        $this->manager = $this->userWithRole('ssc_warehouse_manager', ['organization_id' => $this->warehouse->organization_id]);
    }

    private function balance(): StockBalance
    {
        return StockBalance::query()->where('warehouse_id', $this->warehouse->id)->where('catalog_item_id', $this->item->id)->firstOrFail();
    }

    public function test_receipt_issue_and_adjustment_keep_journal_consistent(): void
    {
        $m1 = $this->stock->receipt($this->warehouse, $this->item, '10.5', '1200.00', $this->manager, ['document_number' => 'NAK-1']);
        $m2 = $this->stock->issue($this->warehouse, $this->item, '3.25', $this->manager, ['comment' => 'IT bo‘limiga']);
        $m3 = $this->stock->adjust($this->warehouse, $this->item, '0.25', 'decrease', $this->manager, ['comment' => 'Inventarizatsiya']);
        $m4 = $this->stock->adjust($this->warehouse, $this->item, '1', 'increase', $this->manager, ['comment' => 'Topildi']);

        $this->assertSame(['10.500', '7.250', '7.000', '8.000'], [$m1->balance_after, $m2->balance_after, $m3->balance_after, $m4->balance_after]);
        $this->assertSame('-3.250', (string) $m2->quantity_change);
        $this->assertMatchesRegularExpression('/^OB-\d{4}-\d{5}$/', $m1->number);
        $this->assertSame('8.000', (string) $this->balance()->quantity);
        $this->assertSame('1200.00', (string) $this->balance()->last_unit_price);

        // Jurnal yig‘indisi balansga teng
        $sum = StockMovement::query()->where('warehouse_id', $this->warehouse->id)->sum('quantity_change');
        $this->assertEquals(8.0, (float) $sum);
    }

    public function test_cannot_issue_or_decrease_more_than_free_stock(): void
    {
        $this->stock->receipt($this->warehouse, $this->item, '5', null, $this->manager);

        try {
            $this->stock->issue($this->warehouse, $this->item, '5.001', $this->manager);
            $this->fail('Manfiy qoldiqqa ruxsat berildi');
        } catch (BusinessRuleException $e) {
            $this->assertSame('insufficient_stock', $e->errorCode);
        }
        $this->expectException(BusinessRuleException::class);
        $this->stock->adjust($this->warehouse, $this->item, '6', 'decrease', $this->manager);
    }

    public function test_reservations_block_free_stock_and_can_be_issued_or_released(): void
    {
        $requester = $this->userWithRole('department_staff');
        $this->stock->receipt($this->warehouse, $this->item, '10', null, $this->manager);
        $requestItem = $this->requestItem($this->item, $requester);

        $reservation = $this->stock->reserve($this->warehouse, $this->item, '6', $requestItem, $requester);
        $this->assertSame('6.000', (string) $this->balance()->reserved_quantity);
        $this->assertSame('4.000', $this->balance()->availableQuantity());

        // Rezervlangan qismni oddiy chiqim bilan berib bo‘lmaydi
        try {
            $this->stock->issue($this->warehouse, $this->item, '5', $this->manager);
            $this->fail();
        } catch (BusinessRuleException) {
        }
        // Mavjuddan ortiq rezerv rad etiladi
        try {
            $this->stock->reserve($this->warehouse, $this->item, '4.5', $this->requestItem($this->item, $requester), $requester);
            $this->fail();
        } catch (BusinessRuleException $e) {
            $this->assertSame('insufficient_stock', $e->errorCode);
        }

        // Qisman berish, keyin qolganini bo‘shatish
        $issued = $this->stock->issueReserved($reservation, '2', $this->manager, 'Qisman');
        $this->assertMatchesRegularExpression('/^OB-\d{4}-\d{5}$/', $issued->document_number);
        $this->assertSame(['8.000', '4.000'], [(string) $this->balance()->quantity, (string) $this->balance()->reserved_quantity]);
        $this->assertSame('active', $reservation->fresh()->status);

        $this->stock->release($reservation, $requester, 'So‘rov bekor qilindi');
        $this->assertSame(['8.000', '0.000'], [(string) $this->balance()->quantity, (string) $this->balance()->reserved_quantity]);
        $this->assertSame('issued', $reservation->fresh()->status);
        // Takroriy bo‘shatish — hech narsa qilmaydi
        $this->assertNull($this->stock->release($reservation->fresh(), $requester));

        $this->expectException(BusinessRuleException::class);
        $this->stock->issueReserved($reservation->fresh(), '1', $this->manager);
    }

    public function test_database_check_constraints_are_last_line_of_defence(): void
    {
        $this->stock->receipt($this->warehouse, $this->item, '1', null, $this->manager);

        $this->expectException(QueryException::class);
        DB::table('stock_balances')->where('id', $this->balance()->id)->update(['quantity' => -1]);
    }

    public function test_reserved_cannot_exceed_quantity_in_database(): void
    {
        $this->stock->receipt($this->warehouse, $this->item, '1', null, $this->manager);

        $this->expectException(QueryException::class);
        DB::table('stock_balances')->where('id', $this->balance()->id)->update(['reserved_quantity' => 2]);
    }

    public function test_journal_is_immutable(): void
    {
        $movement = $this->stock->receipt($this->warehouse, $this->item, '1', null, $this->manager);

        $this->expectException(\LogicException::class);
        $movement->update(['comment' => 'o‘zgartirish']);
    }

    public function test_inactive_warehouse_rejects_receipts(): void
    {
        $this->warehouse->update(['is_active' => false]);

        $this->expectException(BusinessRuleException::class);
        $this->stock->receipt($this->warehouse, $this->item, '1', null, $this->manager);
    }
}
