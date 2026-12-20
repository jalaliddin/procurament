<?php

namespace App\Providers;

use App\Models;
use App\Services\Access\DataScope;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // So‘rov/job doirasida keshlanadi, keyingi so‘rovda yangilanadi.
        $this->app->scoped(DataScope::class);
    }

    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());
        // Production’da migrate:fresh/refresh/reset va db:wipe --force bilan ham bajarilmaydi
        DB::prohibitDestructiveCommands($this->app->isProduction());
        Model::preventLazyLoading(false);

        Relation::enforceMorphMap([
            'user' => Models\User::class,
            'organization' => Models\Organization::class,
            'department' => Models\Department::class,
            'role' => Models\Role::class,
            'category' => Models\Category::class,
            'unit' => Models\Unit::class,
            'catalog_item' => Models\CatalogItem::class,
            'annual_plan' => Models\AnnualPlan::class,
            'annual_plan_item' => Models\AnnualPlanItem::class,
            'warehouse' => Models\Warehouse::class,
            'stock_balance' => Models\StockBalance::class,
            'stock_reservation' => Models\StockReservation::class,
            'purchase_request' => Models\PurchaseRequest::class,
            'purchase_request_item' => Models\PurchaseRequestItem::class,
            'procurement_assignment' => Models\ProcurementAssignment::class,
            'procurement_stage' => Models\ProcurementStage::class,
            'attachment' => Models\Attachment::class,
            'comment' => Models\Comment::class,
            'import_batch' => Models\ImportBatch::class,
            'system_setting' => Models\SystemSetting::class,
            'workflow_transition' => Models\WorkflowTransition::class,
            'request_status' => Models\RequestStatus::class,
            'procurement_stage_template' => Models\ProcurementStageTemplate::class,
        ]);

        Password::defaults(fn () => Password::min(8)->letters()->numbers());

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(240)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by($request->ip()),
            // IP’dan qat’i nazar bitta login uchun (parol tanlashga qarshi qo‘shimcha himoya)
            Limit::perMinute(10)->by('email:'.mb_strtolower((string) $request->input('email'))),
        ]);
        RateLimiter::for('imports', fn (Request $request) => Limit::perMinute(10)->by($request->user()?->id ?: $request->ip()));
    }
}
