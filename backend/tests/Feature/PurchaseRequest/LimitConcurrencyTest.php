<?php

namespace Tests\Feature\PurchaseRequest;

use App\Exceptions\BusinessRuleException;
use App\Models\PurchaseRequest;
use App\Models\User;
use App\Services\Workflow\WorkflowService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\PurchasingFixtures;
use Tests\TestCase;
use Throwable;

/**
 * Parallel yuborilgan so‘rovlar talabnoma limitini birgalikda oshira olmasligi (lockForUpdate + locking read).
 */
class LimitConcurrencyTest extends TestCase
{
    use PurchasingFixtures;

    private const TABLES = [
        'activity_logs', 'approvals', 'purchase_request_items', 'purchase_requests', 'annual_plan_items', 'annual_plans',
        'catalog_items', 'units', 'users', 'departments', 'organizations', 'document_sequences',
    ];

    private array $maxIds = [];

    public function beginDatabaseTransaction(): void
    {
        // Ataylab bo‘sh: bolalar jarayonlari ma’lumotni ko‘rishi kerak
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
        $this->setUpPurchasing();
    }

    protected function tearDown(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (self::TABLES as $table) {
            DB::table($table)->where('id', '>', $this->maxIds[$table] ?? PHP_INT_MAX)->delete();
        }
        DB::table('model_has_roles')->where('model_type', 'user')->where('model_id', '>', $this->maxIds['users'] ?? PHP_INT_MAX)->delete();
        DB::table('model_has_permissions')->where('model_type', 'user')->where('model_id', '>', $this->maxIds['users'] ?? PHP_INT_MAX)->delete();
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        parent::tearDown();
    }

    public function test_parallel_submits_cannot_jointly_exceed_plan_limit(): void
    {
        $plan = $this->approvedPlan([['10', '100.00']]);
        // 5 ta so‘rov × 4 dona = 20 > 10 → faqat 2 tasi yuborilishi mumkin
        $ids = collect(range(1, 5))->map(fn () => $this->makeRequest($plan, [[$this->planItem($plan), '4']])->id)->all();
        $staffId = $this->staff->id;

        $dir = sys_get_temp_dir().'/limit-race-'.uniqid();
        mkdir($dir);
        DB::disconnect();
        $pids = [];
        foreach ($ids as $i => $id) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                try {
                    usleep(random_int(0, 3000));
                    app(WorkflowService::class)->transition(PurchaseRequest::findOrFail($id), 'submit', User::findOrFail($staffId));
                    $result = 'ok';
                } catch (BusinessRuleException $e) {
                    $result = $e->errorCode;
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
        foreach (array_keys($ids) as $i) {
            $results[] = is_file("{$dir}/{$i}") ? file_get_contents("{$dir}/{$i}") : 'error: no result';
            @unlink("{$dir}/{$i}");
        }
        @rmdir($dir);

        $counts = array_count_values($results);
        $this->assertSame(2, $counts['ok'] ?? 0, json_encode($results, JSON_UNESCAPED_UNICODE));
        $this->assertSame(3, $counts['limit_exceeded'] ?? 0, json_encode($results, JSON_UNESCAPED_UNICODE));
        $this->assertSame(2, PurchaseRequest::query()->whereIn('id', $ids)->where('status', 'submitted_to_head')->count());
    }
}
