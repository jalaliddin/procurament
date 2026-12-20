<?php

namespace App\Http\Requests\PurchaseRequest;

use Illuminate\Foundation\Http\FormRequest;

class ReserveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('reserve', $this->route('purchase_request'));
    }

    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'integer', 'exists:warehouses,id'],
            'quantity' => ['required', 'numeric', 'gt:0', 'regex:/^\d{1,12}(\.\d{1,3})?$/'],
            'match_confirmed' => ['required', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['warehouse_id' => 'ombor', 'quantity' => 'miqdor', 'match_confirmed' => 'moslik tasdig‘i'];
    }
}
