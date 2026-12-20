<?php

namespace App\Http\Requests\Warehouse;

use App\Models\Warehouse;
use App\Services\Access\DataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class WarehouseRequest extends FormRequest
{
    public function authorize(): bool
    {
        $warehouse = $this->route('warehouse');

        return $warehouse instanceof Warehouse ? $this->user()->can('update', $warehouse) : $this->user()->can('create', Warehouse::class);
    }

    public function rules(): array
    {
        $warehouse = $this->route('warehouse');

        return [
            'organization_id' => ['required', 'integer', Rule::exists('organizations', 'id')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('warehouses', 'code')->ignore($warehouse?->id)],
            'address' => ['nullable', 'string', 'max:255'],
            'manager_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereNull('deleted_at')],
            'is_active' => ['boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if (! $validator->errors()->has('organization_id') && ! app(DataScope::class)->canAccessOrganization($this->user(), $this->integer('organization_id'))) {
                $validator->errors()->add('organization_id', __('Bu tashkilotga ombor biriktirishga ruxsat yo‘q.'));
            }
        }];
    }
}
