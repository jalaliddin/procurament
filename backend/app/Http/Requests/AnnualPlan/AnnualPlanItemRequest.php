<?php

namespace App\Http\Requests\AnnualPlan;

use App\Enums\ExecutionMethod;
use App\Enums\ItemType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AnnualPlanItemRequest extends FormRequest
{
    private const QTY = ['nullable', 'numeric', 'min:0', 'max:999999999999', 'regex:/^\d+(\.\d{1,3})?$/'];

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
            'q1_quantity' => self::QTY,
            'q2_quantity' => self::QTY,
            'q3_quantity' => self::QTY,
            'q4_quantity' => self::QTY,
            'object_name' => ['nullable', 'string', 'max:500'],
            'contract_number' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:5000'],
            'execution_method' => ['nullable', Rule::enum(ExecutionMethod::class)],
            'executed_before_quantity' => self::QTY,
            'executed_before_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'quantity.regex' => __('Miqdor ko‘pi bilan 3 kasr xonali musbat son bo‘lishi kerak.'),
            'unit_price.regex' => __('Narx ko‘pi bilan 2 kasr xonali son bo‘lishi kerak.'),
            'q1_quantity.regex' => __('Miqdor ko‘pi bilan 3 kasr xonali musbat son bo‘lishi kerak.'),
            'q2_quantity.regex' => __('Miqdor ko‘pi bilan 3 kasr xonali musbat son bo‘lishi kerak.'),
            'q3_quantity.regex' => __('Miqdor ko‘pi bilan 3 kasr xonali musbat son bo‘lishi kerak.'),
            'q4_quantity.regex' => __('Miqdor ko‘pi bilan 3 kasr xonali musbat son bo‘lishi kerak.'),
            'executed_before_quantity.regex' => __('Miqdor ko‘pi bilan 3 kasr xonali musbat son bo‘lishi kerak.'),
            'executed_before_amount.regex' => __('Summa ko‘pi bilan 2 kasr xonali son bo‘lishi kerak.'),
            'catalog_item_id.exists' => __('Katalog elementi topilmadi yoki nofaol.'),
        ];
    }
}
