<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('catalog.manage');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'short_name' => ['required', 'string', 'max:30'],
            'code' => ['required', 'string', 'max:30', Rule::unique('units', 'code')->ignore($this->route('unit')?->id)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
