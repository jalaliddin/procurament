<?php

namespace App\Http\Requests\AnnualPlan;

use App\Enums\ItemType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AnnualPlanItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('annual_plan'));
    }

    public function rules(): array
    {
        return [
            'catalog_item_id' => ['nullable', 'integer', Rule::exists('catalog_items', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'name' => ['required_without:catalog_item_id', 'nullable', 'string', 'max:500'],
            'type' => ['required_without:catalog_item_id', 'nullable', Rule::enum(ItemType::class)],
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->whereNull('deleted_at')],
            'unit_id' => ['required_without:catalog_item_id', 'nullable', 'integer', Rule::exists('units', 'id')],
            'specifications' => ['nullable', 'string', 'max:5000'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999', 'regex:/^\d+(\.\d{1,3})?$/'],
            'unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
            'expected_month' => ['nullable', 'integer', 'between:1,12'],
            'justification' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return [
            'quantity.regex' => __('Miqdor ko‘pi bilan 3 kasr xonali musbat son bo‘lishi kerak.'),
            'unit_price.regex' => __('Narx ko‘pi bilan 2 kasr xonali son bo‘lishi kerak.'),
            'catalog_item_id.exists' => __('Katalog elementi topilmadi yoki nofaol.'),
        ];
    }
}
