<?php

namespace Tests\Concerns;

use App\Models\AnnualPlan;
use App\Models\AnnualPlanItem;
use App\Models\CatalogItem;
use App\Models\Department;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\User;

/** Ombor testlari uchun minimal xarid so‘rovi bandi (Phase 5 servislarisiz). */
trait CreatesRequestItems
{
    protected function requestItem(CatalogItem $item, User $requester, string $quantity = '5', string $status = 'draft'): PurchaseRequestItem
    {
        $plan = AnnualPlan::factory()->create(['department_id' => $requester->department_id ?? Department::factory()->create(['organization_id' => $requester->organization_id])->id, 'created_by' => $requester->id]);
        $planItem = AnnualPlanItem::factory()->create(['annual_plan_id' => $plan->id, 'catalog_item_id' => $item->id, 'unit_id' => $item->unit_id, 'quantity' => 100, 'unit_price' => 10, 'total_amount' => 1000]);
        $request = PurchaseRequest::query()->create([
            'number' => 'PR-T-'.uniqid(),
            'request_date' => now()->toDateString(),
            'organization_id' => $plan->organization_id,
            'department_id' => $plan->department_id,
            'requester_id' => $requester->id,
            'annual_plan_id' => $plan->id,
            'title' => 'Test so‘rov',
            'justification' => 'Test',
            'status' => $status,
        ]);

        return PurchaseRequestItem::query()->create([
            'purchase_request_id' => $request->id,
            'annual_plan_item_id' => $planItem->id,
            'catalog_item_id' => $item->id,
            'name' => $item->name,
            'unit_id' => $item->unit_id,
            'quantity' => $quantity,
            'unit_price' => '10.00',
            'total_amount' => '50.00',
            'purchase_quantity' => $quantity,
            'purchase_amount' => '50.00',
        ]);
    }
}
