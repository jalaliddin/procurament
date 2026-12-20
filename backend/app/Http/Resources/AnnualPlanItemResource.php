<?php

namespace App\Http\Resources;

use App\Models\AnnualPlanItem;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AnnualPlanItem */
class AnnualPlanItemResource extends JsonResource
{
    /** @var array{quantity: string, amount: string}|null */
    private ?array $usage = null;

    public function withUsage(?array $usage): static
    {
        $this->usage = $usage;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $data = [
            'id' => $this->id,
            'line_no' => $this->line_no,
            'catalog_item_id' => $this->catalog_item_id,
            'catalog_item' => $this->whenLoaded('catalogItem', fn () => $this->catalogItem ? ['id' => $this->catalogItem->id, 'code' => $this->catalogItem->code, 'name' => $this->catalogItem->name] : null),
            'name' => $this->name,
            'type' => $this->type->value,
            'type_label' => $this->type->label(),
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn () => $this->category ? ['id' => $this->category->id, 'name' => $this->category->name] : null),
            'unit_id' => $this->unit_id,
            'unit' => $this->whenLoaded('unit', fn () => ['id' => $this->unit->id, 'name' => $this->unit->name, 'short_name' => $this->unit->short_name]),
            'specifications' => $this->specifications,
            'quantity' => (string) $this->quantity,
            'unit_price' => (string) $this->unit_price,
            'total_amount' => (string) $this->total_amount,
            'approved_quantity' => $this->approved_quantity !== null ? (string) $this->approved_quantity : null,
            'approved_unit_price' => $this->approved_unit_price !== null ? (string) $this->approved_unit_price : null,
            'approved_amount' => $this->approved_amount !== null ? (string) $this->approved_amount : null,
            'currency' => $this->currency,
            'expected_month' => $this->expected_month,
            'justification' => $this->justification,
            'q1_quantity' => $this->q1_quantity !== null ? (string) $this->q1_quantity : null,
            'q2_quantity' => $this->q2_quantity !== null ? (string) $this->q2_quantity : null,
            'q3_quantity' => $this->q3_quantity !== null ? (string) $this->q3_quantity : null,
            'q4_quantity' => $this->q4_quantity !== null ? (string) $this->q4_quantity : null,
            'object_name' => $this->object_name,
            'contract_number' => $this->contract_number,
            'note' => $this->note,
            'execution_method' => $this->execution_method?->value,
            'execution_method_label' => $this->execution_method?->label(),
            'executed_before_quantity' => (string) $this->executed_before_quantity,
            'executed_before_amount' => (string) $this->executed_before_amount,
            'status' => $this->status,
        ];

        if ($this->usage !== null) {
            $data['used_quantity'] = $this->usage['quantity'];
            $data['used_amount'] = $this->usage['amount'];
            $data['remaining_quantity'] = $this->approved_quantity !== null ? Money::sub((string) $this->approved_quantity, $this->usage['quantity'], Money::QUANTITY_SCALE) : null;
            $data['remaining_amount'] = $this->approved_amount !== null ? Money::sub((string) $this->approved_amount, $this->usage['amount']) : null;
        }

        return $data;
    }
}
