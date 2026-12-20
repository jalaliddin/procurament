<?php

namespace App\Http\Requests\PurchaseRequest;

use App\Models\AnnualPlan;
use App\Models\PurchaseRequest;
use Illuminate\Foundation\Http\FormRequest;

/** Saqlashdan oldin (forma ichida) limitni ko‘rish. */
class CheckLimitsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $plan = AnnualPlan::query()->find($this->input('annual_plan_id'));
        if (! $plan || ! $this->user()->can('view', $plan)) {
            return $plan === null; // mavjud emas — 422 validatsiyada
        }
        $requestId = $this->input('purchase_request_id');

        return ! $requestId || (($pr = PurchaseRequest::query()->find($requestId)) && $this->user()->can('view', $pr));
    }

    public function rules(): array
    {
        return [
            'annual_plan_id' => ['required', 'integer', 'exists:annual_plans,id'],
            'purchase_request_id' => ['nullable', 'integer'],
            'items' => ['required', 'array', 'max:200'],
            'items.*.annual_plan_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'numeric', 'min:0'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
