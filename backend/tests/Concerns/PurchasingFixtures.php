<?php

namespace Tests\Concerns;

use App\Models\AnnualPlan;
use App\Models\AnnualPlanItem;
use App\Models\CatalogItem;
use App\Models\Department;
use App\Models\Organization;
use App\Models\PurchaseRequest;
use App\Models\Unit;
use App\Models\User;
use App\Services\Purchasing\PurchaseRequestService;
use Illuminate\Http\UploadedFile;

/**
 * Xarid so‘rovi testlari uchun tayyor muhit: bosh tashkilot, IT bo‘limi, boshqa bo‘lim, SSC,
 * standart rollardagi foydalanuvchilar va tasdiqlangan (version 1) yillik talabnoma.
 */
trait PurchasingFixtures
{
    protected Organization $org;

    protected Organization $ssc;

    protected Department $dept;

    protected Department $otherDept;

    protected User $staff;

    protected User $head;

    protected User $otherHead;

    protected User $procurement;

    protected User $management;

    protected User $sscUser;

    protected Unit $unit;

    /** UNIQUE(department_id, year): har bir talabnoma uchun keyingi yil */
    private int $planYearOffset = 0;

    protected CatalogItem $laptop;

    protected function setUpPurchasing(): void
    {
        $this->org = Organization::factory()->create(['type' => 'head']);
        $this->ssc = Organization::factory()->create(['type' => 'ssc', 'parent_id' => $this->org->id]);
        $this->dept = Department::factory()->create(['organization_id' => $this->org->id, 'name' => 'IT bo‘limi']);
        $this->otherDept = Department::factory()->create(['organization_id' => $this->org->id, 'name' => 'Xo‘jalik bo‘limi']);

        $this->staff = $this->userWithRole('department_staff', ['organization_id' => $this->org->id, 'department_id' => $this->dept->id]);
        $this->head = $this->userWithRole('department_head', ['organization_id' => $this->org->id, 'department_id' => $this->dept->id]);
        $this->otherHead = $this->userWithRole('department_head', ['organization_id' => $this->org->id, 'department_id' => $this->otherDept->id]);
        $this->procurement = $this->userWithRole('procurement_officer', ['organization_id' => $this->org->id, 'department_id' => $this->otherDept->id]);
        $this->management = $this->userWithRole('management', ['organization_id' => $this->org->id]);
        $this->sscUser = $this->userWithRole('ssc_specialist', ['organization_id' => $this->ssc->id]);

        $this->unit = Unit::factory()->create();
        $this->laptop = CatalogItem::factory()->create(['unit_id' => $this->unit->id, 'name' => 'Noutbuk']);
    }

    /**
     * Tasdiqlangan talabnoma. $items: [[qty, price, ?catalogItem], ...]
     */
    protected function approvedPlan(array $items = [['10', '1000.00']], ?Department $dept = null): AnnualPlan
    {
        $dept ??= $this->dept;
        $plan = AnnualPlan::factory()->create([
            'organization_id' => $dept->organization_id,
            'department_id' => $dept->id,
            'year' => (int) now()->year + $this->planYearOffset++,
            'status' => 'approved',
            'version' => 1,
            'created_by' => $this->staff->id,
        ]);
        foreach (array_values($items) as $i => $row) {
            [$qty, $price] = $row;
            $catalog = $row[2] ?? $this->laptop;
            $total = bcmul($qty, $price, 2);
            AnnualPlanItem::factory()->create([
                'annual_plan_id' => $plan->id,
                'line_no' => $i + 1,
                'catalog_item_id' => $catalog?->id,
                'name' => $catalog?->name ?? 'Yangi band',
                'unit_id' => $catalog?->unit_id ?? $this->unit->id,
                'quantity' => $qty,
                'unit_price' => $price,
                'total_amount' => $total,
                'approved_quantity' => $qty,
                'approved_unit_price' => $price,
                'approved_amount' => $total,
                'status' => 'approved',
            ]);
        }

        return $plan->fresh();
    }

    /** @param array<int, array{0: AnnualPlanItem|int, 1: string, 2?: string}> $lines [planItem, qty, ?price] */
    protected function makeRequest(AnnualPlan $plan, array $lines, ?User $user = null): PurchaseRequest
    {
        return app(PurchaseRequestService::class)->create($user ?? $this->staff, [
            'annual_plan_id' => $plan->id,
            'title' => 'Kompyuter texnikasi',
            'justification' => 'Yangi xodimlar uchun',
            'items' => array_map(fn ($l) => [
                'annual_plan_item_id' => $l[0] instanceof AnnualPlanItem ? $l[0]->id : $l[0],
                'quantity' => $l[1],
                'unit_price' => $l[2] ?? null,
            ], $lines),
        ]);
    }

    protected function planItem(AnnualPlan $plan, int $line = 1): AnnualPlanItem
    {
        return AnnualPlanItem::query()->where('annual_plan_id', $plan->id)->where('line_no', $line)->firstOrFail();
    }

    protected function act(User $user, PurchaseRequest $request, string $action, array $body = [])
    {
        return $this->actingAs($user)->postJson("/api/v1/purchase-requests/{$request->id}/transitions/{$action}", $body);
    }

    /** Bo‘lim boshlig‘i EDO xatini ilova qilib so‘rovni SSCga yuboradi (multipart). */
    protected function sendToSsc(PurchaseRequest $request, ?User $by = null, array $overrides = [])
    {
        return $this->actingAs($by ?? $this->head)->post("/api/v1/purchase-requests/{$request->id}/send-to-ssc", $overrides + [
            'files' => [UploadedFile::fake()->create('edo-xat.pdf', 120, 'application/pdf')],
            'letter_number' => '01-12/345',
            'letter_date' => now('Asia/Tashkent')->toDateString(),
        ], ['Accept' => 'application/json']);
    }

    /** Qoralamadan «SSCga yuborilgan» holatigacha: xodim → bo‘lim boshlig‘i → xaridlar bo‘limi → EDO xati. */
    protected function advanceToSsc(PurchaseRequest $request): void
    {
        $this->act($this->staff, $request, 'submit')->assertOk();
        $this->act($this->head, $request, 'approve')->assertOk();
        $this->act($this->procurement, $request, 'approve')->assertOk();
        $this->sendToSsc($request)->assertOk();
    }
}
