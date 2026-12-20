<?php

namespace Tests\Feature\Seed;

use App\Models\ActivityLog;
use App\Models\AnnualPlan;
use App\Models\Attachment;
use App\Models\CatalogItem;
use App\Models\ProcurementAssignment;
use App\Models\PurchaseRequest;
use App\Models\StockBalance;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** §13 demo seed: haqiqiy servislar orqali, izchil ma’lumot; production’da demo yo‘q. */
class DemoSeedTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_demo_seed_builds_consistent_data_through_services(): void
    {
        Carbon::setTestNow('2026-12-15 07:00:00');
        $this->seed(DatabaseSeeder::class);

        // Seeder vaqtni o‘z holatiga qaytaradi
        $this->assertSame('2026-12-15 07:00:00', now()->format('Y-m-d H:i:s'));

        $this->assertSame([
            'cancelled' => 1, 'completed' => 2, 'draft' => 1, 'in_procurement' => 3, 'procurement_agreed' => 1,
            'procurement_review' => 1, 'rejected' => 1, 'returned' => 1, 'sent_to_ssc' => 1, 'submitted_to_head' => 1,
        ], PurchaseRequest::query()->pluck('status')->countBy()->sortKeys()->all());

        $this->assertSame(['approved' => 2, 'submitted' => 1], AnnualPlan::query()->get()->countBy(fn ($p) => $p->status->value)->sortKeys()->all());
        $this->assertTrue(AnnualPlan::query()->where('year', 2026)->count() === 3);
        $this->assertSame(17, CatalogItem::query()->count());

        // Ombor: manfiy qoldiq yoki qoldiqdan ortiq rezerv yo‘q
        $this->assertSame(0, StockBalance::query()->where(fn ($q) => $q->where('quantity', '<', 0)->orWhereColumn('reserved_quantity', '>', 'quantity'))->count());

        // SSC: 6 topshiriq, har biri EDO xati bilan yuborilgan (tizim PDF xati yo‘q); bittasi kechikmoqda
        $this->assertSame(6, ProcurementAssignment::query()->count());
        $this->assertSame(6, Attachment::query()->where('document_type', 'edo_letter')->where('is_current', true)->count());
        $this->assertSame(0, Attachment::query()->where('document_type', 'assignment_letter')->count());
        $this->assertSame(6, ProcurementAssignment::query()->where('letter_number', 'like', '01-12/%')->count());
        $this->assertSame(1, ProcurementAssignment::query()->active()->overdue('2026-12-15')->count());
        // Yakunlanganlardan biri o‘z vaqtida, biri kechikib (dashboard monitoringi uchun)
        $completed = ProcurementAssignment::query()->where('status', 'completed')->get();
        $this->assertEqualsCanonicalizing([true, false], $completed->map(fn ($a) => $a->completed_at->timezone('Asia/Tashkent')->toDateString() <= $a->due_date->toDateString())->all());

        // Sanalar yil ichida, kelajakda emas
        $this->assertSame(0, ActivityLog::query()->where('created_at', '>', now())->count());
        $this->assertSame(0, ActivityLog::query()->where('created_at', '<', '2026-01-01 00:00:00')->count());
        $this->assertGreaterThanOrEqual(6, PurchaseRequest::query()->get()->map(fn ($r) => $r->request_date->month)->unique()->count());

        // Qayta ishga tushirish hech narsa qo‘shmaydi
        $this->seed(DemoSeeder::class);
        $this->assertSame(13, PurchaseRequest::query()->count());

        $this->assertTrue(User::query()->where('email', 'at.xodim@procurament.test')->exists());
    }

    public function test_demo_seed_at_start_of_year_compresses_dates(): void
    {
        Carbon::setTestNow('2027-01-02 05:00:00');
        $this->seed(DatabaseSeeder::class);

        $this->assertSame(13, PurchaseRequest::query()->count());
        $this->assertSame(0, ActivityLog::query()->where('created_at', '>', now())->count());
        $this->assertSame(0, ActivityLog::query()->where('created_at', '<', '2026-12-31 19:00:00')->count());
    }

    public function test_production_seed_has_no_demo_data(): void
    {
        $this->app['env'] = 'production';
        try {
            $this->seed(DatabaseSeeder::class);
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertFalse(User::query()->where('email', 'like', '%@procurament.test')->exists());
        $this->assertSame(0, PurchaseRequest::query()->count());
        $this->assertSame(0, CatalogItem::query()->count());
    }
}
