<?php

namespace App\Services\Planning;

use App\Enums\AnnualPlanStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AnnualPlan;
use App\Models\AnnualPlanItem;
use App\Models\AnnualPlanVersion;
use App\Models\CatalogItem;
use App\Models\Department;
use App\Models\User;
use App\Services\Audit\ActivityLogger;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AnnualPlanService
{
    public function __construct(
        private readonly ActivityLogger $logger,
        private readonly PlanUsageService $usage,
    ) {}

    public function create(User $user, array $data): AnnualPlan
    {
        $department = Department::query()->findOrFail($data['department_id']);
        $year = (int) $data['year'];

        if (AnnualPlan::withTrashed()->where('department_id', $department->id)->where('year', $year)->exists()) {
            throw ValidationException::withMessages([
                'year' => __(':year yil uchun «:dept» bo‘limining talabnomasi allaqachon mavjud.', ['year' => $year, 'dept' => $department->name]),
            ]);
        }

        $plan = AnnualPlan::create([
            'organization_id' => $department->organization_id,
            'department_id' => $department->id,
            'year' => $year,
            'title' => $data['title'] ?? __(':year yil uchun yillik talabnoma — :dept', ['year' => $year, 'dept' => $department->name]),
            'status' => AnnualPlanStatus::Draft,
            'currency' => config('procurement.currency', 'UZS'),
            'created_by' => $user->id,
        ]);
        $this->logger->log('annual_plan.created', $plan, ['new_status' => 'draft', 'causer' => $user]);

        return $plan;
    }

    /**
     * Bandlarni o‘zgartirishdan oldin talabnoma qatorini bloklaydi va tahrirlanadigan holatini tekshiradi.
     * Tranzaksiya ichida chaqirilishi shart.
     */
    public function lockEditable(AnnualPlan $plan): AnnualPlan
    {
        /** @var AnnualPlan $locked */
        $locked = AnnualPlan::query()->whereKey($plan->id)->lockForUpdate()->firstOrFail();
        if (! $locked->isEditable()) {
            throw new BusinessRuleException(__('Talabnoma «:status» holatida — uni tahrirlab bo‘lmaydi.', ['status' => $locked->status->label()]), [], 'not_editable');
        }

        return $locked;
    }

    public function addItem(AnnualPlan $plan, array $data, User $user): AnnualPlanItem
    {
        return DB::transaction(function () use ($plan, $data, $user) {
            $plan = $this->lockEditable($plan);
            $item = $this->createItem($plan, $data);
            $this->recalculate($plan);
            $this->logger->log('annual_plan.item_added', $item, ['context' => $plan, 'causer' => $user, 'properties' => $this->itemLogData($item)]);

            return $item;
        });
    }

    /** Importer va addItem uchun umumiy: bloklangan talabnoma ichida band yaratadi (summa qayta hisoblanmaydi). */
    public function createItem(AnnualPlan $plan, array $data): AnnualPlanItem
    {
        $attributes = $this->prepareItem($data);
        $attributes['annual_plan_id'] = $plan->id;
        $attributes['line_no'] = ((int) AnnualPlanItem::query()->where('annual_plan_id', $plan->id)->max('line_no')) + 1;
        $attributes['currency'] = $plan->currency;
        $attributes['status'] = 'new';

        return AnnualPlanItem::create($attributes);
    }

    public function updateItem(AnnualPlanItem $item, array $data, User $user): AnnualPlanItem
    {
        return DB::transaction(function () use ($item, $data, $user) {
            $plan = $this->lockEditable($item->plan);
            /** @var AnnualPlanItem $item */
            $item = AnnualPlanItem::query()->whereKey($item->id)->lockForUpdate()->firstOrFail();
            $before = $this->itemLogData($item);
            $attributes = $this->prepareItem($data, $item);

            if ($item->requestItems()->exists()) {
                if ((int) $attributes['unit_id'] !== $item->unit_id || ($attributes['catalog_item_id'] ?? null) !== $item->catalog_item_id) {
                    throw new BusinessRuleException(__('Bandga xarid so‘rovi bog‘langan: katalog elementi va o‘lchov birligini o‘zgartirib bo‘lmaydi.'));
                }
                $used = $this->usage->forItem($item);
                if (Money::compare($attributes['quantity'], $used['quantity']) < 0 || Money::compare($attributes['total_amount'], $used['amount']) < 0) {
                    throw new BusinessRuleException(__('Miqdor yoki summa xarid so‘rovlarida ishlatilganidan (:qty / :amount) kam bo‘lishi mumkin emas.', [
                        'qty' => $used['quantity'], 'amount' => $used['amount'],
                    ]), [], 'below_usage');
                }
            }

            $item->fill($attributes);
            if ($item->isApproved() && $item->isDirty(['quantity', 'unit_price', 'name', 'specifications', 'catalog_item_id', 'unit_id'])) {
                $item->status = 'modified';
            }
            $item->save();
            $this->recalculate($plan);
            $this->logger->log('annual_plan.item_updated', $item, ['context' => $plan, 'causer' => $user, 'properties' => ['before' => $before, 'after' => $this->itemLogData($item)]]);

            return $item;
        });
    }

    public function deleteItem(AnnualPlanItem $item, User $user): void
    {
        DB::transaction(function () use ($item, $user) {
            $plan = $this->lockEditable($item->plan);
            if ($item->requestItems()->exists()) {
                throw new BusinessRuleException(__('Bandga xarid so‘rovi bog‘langan — uni o‘chirib bo‘lmaydi.'));
            }
            $data = $this->itemLogData($item);
            $item->delete();
            $this->renumber($plan);
            $this->recalculate($plan);
            $this->logger->log('annual_plan.item_deleted', $plan, ['causer' => $user, 'properties' => $data]);
        });
    }

    public function recalculate(AnnualPlan $plan): void
    {
        $total = AnnualPlanItem::query()->where('annual_plan_id', $plan->id)->selectRaw('COALESCE(SUM(total_amount),0) as s')->value('s');
        $plan->forceFill(['total_amount' => Money::normalize((string) $total)])->save();
    }

    /** Tasdiqlash: approved_* qiymatlarini yangilaydi va to‘liq snapshot versiyasini yaratadi. */
    public function approve(AnnualPlan $plan, User $user): AnnualPlanVersion
    {
        $this->assertCoversUsage($plan);

        AnnualPlanItem::query()->where('annual_plan_id', $plan->id)->update([
            'approved_quantity' => DB::raw('quantity'),
            'approved_unit_price' => DB::raw('unit_price'),
            'approved_amount' => DB::raw('total_amount'),
            'status' => 'approved',
            'updated_at' => now(),
        ]);

        $this->recalculate($plan);
        $plan->version = $plan->version + 1;
        $plan->approved_at = now();
        $plan->approved_by = $user->id;
        $plan->approved_total_amount = $plan->total_amount;

        return AnnualPlanVersion::create([
            'annual_plan_id' => $plan->id,
            'version' => $plan->version,
            'snapshot' => $this->snapshot($plan),
            'total_amount' => $plan->total_amount,
            'approved_by' => $user->id,
            'approved_at' => $plan->approved_at,
        ]);
    }

    /** Qayta tasdiqlashda band miqdori xarid so‘rovlarida ishlatilganidan kam bo‘lmasligi kerak. */
    public function assertCoversUsage(AnnualPlan $plan): void
    {
        // Bandlar bloklanadi: parallel yuborilayotgan xarid so‘rovi bilan limit tekshiruvi ketma-ket bajariladi
        $items = AnnualPlanItem::query()->where('annual_plan_id', $plan->id)->orderBy('id')->lockForUpdate()->get(['id', 'line_no', 'quantity', 'total_amount']);
        $usage = $this->usage->usage($items->pluck('id')->all());
        foreach ($items as $item) {
            $used = $usage[$item->id];
            if (Money::compare((string) $item->quantity, $used['quantity']) < 0 || Money::compare((string) $item->total_amount, $used['amount']) < 0) {
                throw new BusinessRuleException(__(':line-band: miqdor/summa xarid so‘rovlarida ishlatilganidan kam.', ['line' => $item->line_no]), [], 'below_usage');
            }
        }
    }

    public function snapshot(AnnualPlan $plan): array
    {
        $plan->loadMissing(['organization:id,name', 'department:id,name']);
        $items = AnnualPlanItem::query()->where('annual_plan_id', $plan->id)
            ->with(['unit:id,name,short_name', 'category:id,name', 'catalogItem:id,code'])
            ->orderBy('line_no')->orderBy('id')->get();

        return [
            'plan' => [
                'id' => $plan->id,
                'title' => $plan->title,
                'year' => $plan->year,
                'organization' => $plan->organization?->name,
                'department' => $plan->department?->name,
                'currency' => $plan->currency,
                'total_amount' => (string) $plan->total_amount,
            ],
            'items' => $items->map(fn (AnnualPlanItem $i) => [
                'id' => $i->id,
                'line_no' => $i->line_no,
                'catalog_item_id' => $i->catalog_item_id,
                'catalog_code' => $i->catalogItem?->code,
                'name' => $i->name,
                'type' => $i->type->value,
                'category' => $i->category?->name,
                'unit' => $i->unit?->short_name ?: $i->unit?->name,
                'specifications' => $i->specifications,
                'quantity' => (string) $i->quantity,
                'unit_price' => (string) $i->unit_price,
                'total_amount' => (string) $i->total_amount,
                'expected_month' => $i->expected_month,
                'justification' => $i->justification,
                'quarters' => array_map(fn ($k) => $i->{$k} !== null ? (string) $i->{$k} : null, AnnualPlanItem::QUARTERS),
                'object_name' => $i->object_name,
                'contract_number' => $i->contract_number,
                'note' => $i->note,
                'execution_method' => $i->execution_method?->value,
                'executed_before_quantity' => (string) $i->executed_before_quantity,
                'executed_before_amount' => (string) $i->executed_before_amount,
            ])->all(),
        ];
    }

    /**
     * Katalogdan tanlansa nom, tur, kategoriya, birlik katalogdan olinadi (snapshot).
     * Summa = miqdor × narx (bcmath, 2 xona).
     */
    public function prepareItem(array $data, ?AnnualPlanItem $existing = null): array
    {
        $catalogId = $data['catalog_item_id'] ?? null;
        $attributes = [
            'catalog_item_id' => $catalogId ? (int) $catalogId : null,
            'name' => $data['name'] ?? $existing?->name,
            'type' => $data['type'] ?? $existing?->type?->value ?? 'goods',
            'category_id' => $data['category_id'] ?? null,
            'unit_id' => $data['unit_id'] ?? $existing?->unit_id,
            'specifications' => $data['specifications'] ?? null,
            'quantity' => Money::normalize($data['quantity'], Money::QUANTITY_SCALE),
            'unit_price' => Money::normalize($data['unit_price']),
            'expected_month' => $data['expected_month'] ?? null,
            'justification' => $data['justification'] ?? null,
        ];

        if ($catalogId) {
            $catalog = CatalogItem::query()->findOrFail($catalogId);
            $attributes['name'] = $catalog->name;
            $attributes['type'] = $catalog->type->value;
            $attributes['category_id'] = $catalog->category_id;
            $attributes['unit_id'] = $catalog->unit_id;
            $attributes['specifications'] = ($data['specifications'] ?? null) ?: ($catalog->specificationsText() ?: null);
        }

        if (! $attributes['name'] || ! $attributes['unit_id']) {
            throw ValidationException::withMessages(['name' => __('Katalogda yo‘q band uchun nom va o‘lchov birligi majburiy.')]);
        }
        $attributes['total_amount'] = Money::multiply($attributes['quantity'], $attributes['unit_price']);

        return $attributes + $this->templateFields($data, $attributes);
    }

    /**
     * Talabnoma shaklidagi qo‘shimcha maydonlar. Choraklar ko‘rsatilsa, yig‘indisi umumiy miqdorga teng bo‘lishi shart.
     * Tizimdan oldin bajarilgan summa ko‘rsatilmasa — miqdor × narx.
     */
    private function templateFields(array $data, array $attributes): array
    {
        $fields = [];
        $sum = Money::zero(Money::QUANTITY_SCALE);
        $any = false;
        foreach (AnnualPlanItem::QUARTERS as $key) {
            $value = isset($data[$key]) && $data[$key] !== '' ? Money::normalize((string) $data[$key], Money::QUANTITY_SCALE) : null;
            $fields[$key] = $value;
            if ($value !== null && Money::isPositive($value)) {
                $any = true;
                $sum = Money::addQty($sum, $value);
            }
        }
        if (! $any) {
            $fields = array_fill_keys(AnnualPlanItem::QUARTERS, null);
        } elseif (Money::compare($sum, $attributes['quantity']) !== 0) {
            throw ValidationException::withMessages(['q1_quantity' => __('Choraklar yig‘indisi (:sum) umumiy miqdorga (:qty) teng bo‘lishi kerak.', [
                'sum' => Money::trimQty($sum), 'qty' => Money::trimQty($attributes['quantity']),
            ])]);
        }

        $executedQty = Money::normalize((string) ($data['executed_before_quantity'] ?? '0') ?: '0', Money::QUANTITY_SCALE);
        $executedAmount = isset($data['executed_before_amount']) && $data['executed_before_amount'] !== ''
            ? Money::normalize((string) $data['executed_before_amount'])
            : Money::multiply($executedQty, $attributes['unit_price']);

        return $fields + [
            'object_name' => $data['object_name'] ?? null,
            'contract_number' => $data['contract_number'] ?? null,
            'note' => $data['note'] ?? null,
            'execution_method' => $data['execution_method'] ?? null,
            'executed_before_quantity' => $executedQty,
            'executed_before_amount' => $executedAmount,
        ];
    }

    private function renumber(AnnualPlan $plan): void
    {
        $ids = AnnualPlanItem::query()->where('annual_plan_id', $plan->id)->orderBy('line_no')->orderBy('id')->pluck('id');
        foreach ($ids as $index => $id) {
            AnnualPlanItem::query()->whereKey($id)->where('line_no', '!=', $index + 1)->update(['line_no' => $index + 1]);
        }
    }

    private function itemLogData(AnnualPlanItem $item): array
    {
        return $item->only(['line_no', 'catalog_item_id', 'name', 'unit_id', 'quantity', 'unit_price', 'total_amount', 'expected_month', 'executed_before_quantity', 'executed_before_amount']);
    }
}
