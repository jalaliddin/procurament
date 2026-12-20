<?php

namespace App\Http\Requests\Warehouse;

use App\Models\Warehouse;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $warehouse = Warehouse::query()->find($this->integer('warehouse_id'));

        // Ombor topilmasa — validatsiya xatosi (exists), aks holda ruxsat tekshiruvi
        return $warehouse === null ? $this->user()->can('stock.manage') : $this->user()->can('manageStock', $warehouse);
    }

    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->whereNull('deleted_at')],
            'catalog_item_id' => ['required', 'integer', Rule::exists('catalog_items', 'id')->whereNull('deleted_at')],
            'type' => ['required', Rule::in(['receipt', 'issue', 'adjustment'])],
            'direction' => ['required_if:type,adjustment', 'nullable', Rule::in(['increase', 'decrease'])],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999999', 'regex:/^\d+(\.\d{1,3})?$/'],
            'unit_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999999999', 'regex:/^\d+(\.\d{1,2})?$/'],
            'document_number' => ['nullable', 'string', 'max:100'],
            'comment' => [Rule::requiredIf(fn () => in_array($this->input('type'), ['issue', 'adjustment'], true)), 'nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return [
            'comment.required' => __('Chiqim va tuzatish uchun izoh (asos) majburiy.'),
            'quantity.regex' => __('Miqdor ko‘pi bilan 3 kasr xonali musbat son bo‘lishi kerak.'),
        ];
    }
}
