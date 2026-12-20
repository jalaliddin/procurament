<?php

namespace App\Http\Requests\PurchaseRequest;

use App\Models\AnnualPlan;
use App\Models\PurchaseRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PurchaseRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var PurchaseRequest|null $request */
        $request = $this->route('purchase_request');

        return $request
            ? $this->user()->can('update', $request)
            : $this->user()->can('create', PurchaseRequest::class);
    }

    public function rules(): array
    {
        $creating = $this->route('purchase_request') === null;

        return [
            'annual_plan_id' => [$creating ? 'required' : 'prohibited', 'integer', 'exists:annual_plans,id'],
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'justification' => [$creating ? 'required' : 'sometimes', 'string', 'max:5000'],
            'needed_by' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'items' => [$creating ? 'required' : 'sometimes', 'array', 'min:1', 'max:200'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.annual_plan_item_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
            'items.*.unit_price' => ['nullable', 'numeric', 'gt:0', 'regex:/^\d{1,16}(\.\d{1,2})?$/'],
            'items.*.specifications' => ['nullable', 'string', 'max:5000'],
            'items.*.comment' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'annual_plan_id' => 'yillik talabnoma',
            'title' => 'so‘rov nomi',
            'justification' => 'asoslash',
            'needed_by' => 'kerak bo‘lgan sana',
            'items' => 'bandlar',
            'items.*.annual_plan_item_id' => 'talabnoma bandi',
            'items.*.quantity' => 'miqdor',
            'items.*.unit_price' => 'narx',
        ];
    }

    public function messages(): array
    {
        return [
            'items.*.annual_plan_item_id.distinct' => 'Bitta talabnoma bandi so‘rovda faqat bir marta tanlanadi.',
            'items.*.quantity.regex' => 'Miqdor ko‘pi bilan 3 xona kasr bilan kiritiladi.',
            'items.*.unit_price.regex' => 'Narx ko‘pi bilan 2 xona kasr bilan kiritiladi.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $planId = $this->input('annual_plan_id');
            if (! $planId || $validator->errors()->has('annual_plan_id')) {
                return;
            }
            $plan = AnnualPlan::query()->find($planId);
            if ($plan && ! $this->user()->can('view', $plan)) {
                $validator->errors()->add('annual_plan_id', __('Bu yillik talabnoma sizning doirangizda emas.'));
            }
        }];
    }
}
