<?php

namespace Tests\Feature\Warehouse;

use App\Exceptions\BusinessRuleException;
use App\Models\CatalogItem;
use App\Models\PurchaseRequestItem;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Stock\StockService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesRequestItems;
use Tests\TestCase;
use Throwable;

/**
 * Haqiqiy parallel jarayonlar (pcntl_fork, alohida DB ulanishlari) bilan race condition testi.
 * Bolalar jarayonlari ma’lumotni ko‘rishi uchun test tranzaksiyasi o‘chiriladi va oxirida tozalanadi.
 */
class StockConcurrencyTest extends TestCase
{
    use CreatesRequestItems;

    private array $maxIds = [];

    private const TABLES = [
        'stock_movements', 'stock_reservations', 'purchase_request_items', 'purchase_requests', 'annual_plan_items', 'annual_plans',
        'stock_balances', 'catalog_items', 'categories', 'units', 'warehouses', 'users', 'departments', 'organizations', 'document_sequences',
    ];

    public function beginDatabaseTransaction(): void
    {
        // Ataylab bo‘sh: ma’lumot commit qilinadi
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (! function_exists('pcntl_fork') || ! function_exists('posix_kill')) {
            $this->markTestSkipped('pcntl/posix kengaytmasi yo‘q');
        }
        foreach (self::TABLES as $table) {
            $this->maxIds[$table] = (int) DB::table($table)->max('id');
        }
    }

    protected function tearDown(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (self::TABLES as $table) {
            DB::table($table)->where('id', '>', $this->maxIds[$table] ?? PHP_INT_MAX)->delete();
        }
        DB::table('model_has_roles')->where('model_type', 'user')->where('model_id', '>', $this->maxIds['users'] ?? PHP_INT_MAX)->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        parent::tearDown();
    }

    /**
     * @param  callable(int): void  $work  bola jarayonida bajariladi
     * @return array<int, string> natijalar: ok | insufficient | error: …
     */
    private function runInParallel(int $workers, callable $work): array
    {
        $dir = sys_get_temp_dir().'/race-'.uniqid();
        mkdir($dir);
        DB::disconnect();
        $pids = [];
        for ($i = 0; $i < $workers; $i++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                try {
                    usleep(random_int(0, 2000));
                    $work($i);
                    $result = 'ok';
                } catch (BusinessRuleException $e) {
                    $result = $e->errorCode === 'insufficient_stock' ? 'insufficient' : 'error: '.$e->getMessage();
                } catch (Throwable $e) {
                    $result = 'error: '.$e->getMessage();
                }
                file_put_contents("{$dir}/{$i}", $result);
                posix_kill(posix_getpid(), SIGKILL);
            }
            $pids[] = $pid;
        }
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        DB::reconnect();
        $results = [];
        for ($i = 0; $i < $workers; $i++) {
            $results[$i] = is_file("{$dir}/{$i}") ? file_get_contents("{$dir}/{$i}") : 'error: no result';
            @unlink("{$dir}/{$i}");
        }
        @rmdir($dir);

        return $results;
    }

    public function test_parallel_issues_never_drive_stock_negative(): void
    {
        $warehouse = Warehouse::factory()->create();
        $item = CatalogItem::factory()->create();
        $manager = $this->userWithRole('ssc_warehouse_manager', ['organization_id' => $warehouse->organization_id]);
        app(StockService::class)->receipt($warehouse, $item, '10', null, $manager);

        // 8 ta jarayon bir vaqtda 2 tadan chiqim qiladi — faqat 5 tasi muvaffaqiyatli bo‘lishi kerak
        $results = $this->runInParallel(8, fn () => app(StockService::class)->issue(Warehouse::find($warehouse->id), CatalogItem::find($item->id), '2', User::find($manager->id)));

        $counts = array_count_values($results);
        $this->assertSame(5, $counts['ok'] ?? 0, json_encode($results, JSON_UNESCAPED_UNICODE));
        $this->assertSame(3, $counts['insufficient'] ?? 0, json_encode($results, JSON_UNESCAPED_UNICODE));

        $balance = StockBalance::query()->where('warehouse_id', $warehouse->id)->where('catalog_item_id', $item->id)->first();
        $this->assertSame('0.000', (string) $balance->quantity);
        $movements = StockMovement::query()->where('warehouse_id', $warehouse->id)->orderBy('id')->get();
        $this->assertSame('0.000', (string) $movements->last()->balance_after);
        $this->assertEquals(0.0, (float) $movements->sum('quantity_change'));
        // Jurnaldagi balance_after ketma-ketligi uzluksiz: 10, 8, 6, 4, 2, 0
        $this->assertSame(['10.000', '8.000', '6.000', '4.000', '2.000', '0.000'], $movements->pluck('balance_after')->map(fn ($v) => (string) $v)->all());
        $this->assertSame($movements->count(), $movements->pluck('number')->unique()->count());
    }

    public function test_parallel_reservations_do_not_exceed_available_stock(): void
    {
        $warehouse = Warehouse::factory()->create();
        $item = CatalogItem::factory()->create();
        $manager = $this->userWithRole('ssc_warehouse_manager', ['organization_id' => $warehouse->organization_id]);
        $requester = $this->userWithRole('department_staff');
        app(StockService::class)->receipt($warehouse, $item, '7', null, $manager);
        $requestItems = collect(range(1, 6))->map(fn () => $this->requestItem($item, $requester, '3')->id)->all();

        $results = $this->runInParallel(6, fn (int $i) => app(StockService::class)->reserve(
            Warehouse::find($warehouse->id), CatalogItem::find($item->id), '3', PurchaseRequestItem::find($requestItems[$i]), User::find($requester->id)
        ));

        $counts = array_count_values($results);
        $this->assertSame(2, $counts['ok'] ?? 0, json_encode($results, JSON_UNESCAPED_UNICODE));
        $balance = StockBalance::query()->where('warehouse_id', $warehouse->id)->where('catalog_item_id', $item->id)->first();
        $this->assertSame('6.000', (string) $balance->reserved_quantity);
        $this->assertSame(2, DB::table('stock_reservations')->where('catalog_item_id', $item->id)->count());
    }

    public function test_parallel_movements_on_different_items_get_unique_numbers_without_deadlock(): void
    {
        $warehouse = Warehouse::factory()->create();
        $manager = $this->userWithRole('ssc_warehouse_manager', ['organization_id' => $warehouse->organization_id]);
        $items = CatalogItem::factory()->count(6)->create()->pluck('id')->all();

        $results = $this->runInParallel(6, fn (int $i) => app(StockService::class)->receipt(Warehouse::find($warehouse->id), CatalogItem::find($items[$i]), '1', null, User::find($manager->id)));

        $this->assertSame(['ok'], array_values(array_unique($results)), json_encode($results, JSON_UNESCAPED_UNICODE));
        $numbers = StockMovement::query()->where('warehouse_id', $warehouse->id)->pluck('number');
        $this->assertCount(6, $numbers->unique());
    }
}
