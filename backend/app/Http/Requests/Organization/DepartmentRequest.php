<?php

namespace App\Http\Requests\Organization;

use App\Models\Department;
use App\Services\Access\DataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $model = $this->route('department');

        return $model ? $this->user()->can('update', $model) : $this->user()->can('create', Department::class);
    }

    public function rules(): array
    {
        $department = $this->route('department');
        $orgId = $this->input('organization_id', $department?->organization_id);

        return [
            'organization_id' => ['required', 'integer', Rule::exists('organizations', 'id')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_\-\.]+$/',
                Rule::unique('departments', 'code')->where('organization_id', $orgId)->ignore($department?->id)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->input('organization_id') && ! app(DataScope::class)->canAccessOrganization($this->user(), (int) $this->input('organization_id'))) {
                $validator->errors()->add('organization_id', __('Tanlangan tashkilot sizning doirangizda emas.'));
            }
        }];
    }
}
