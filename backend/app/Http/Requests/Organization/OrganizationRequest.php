<?php

namespace App\Http\Requests\Organization;

use App\Models\Organization;
use App\Services\Access\DataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class OrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $model = $this->route('organization');

        return $model ? $this->user()->can('update', $model) : $this->user()->can('create', Organization::class);
    }

    public function rules(): array
    {
        $id = $this->route('organization')?->id;

        return [
            'parent_id' => ['nullable', 'integer', Rule::exists('organizations', 'id')->whereNull('deleted_at')],
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_\-\.]+$/', Rule::unique('organizations', 'code')->ignore($id)],
            'type' => ['required', Rule::in(array_keys(Organization::TYPES))],
            'tin' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $parentId = $this->input('parent_id');
            $current = $this->route('organization');
            $scope = app(DataScope::class);
            if ($current && $parentId && in_array((int) $parentId, $scope->descendantIds($current->id), true)) {
                $validator->errors()->add('parent_id', __('Tashkilotni o‘zining quyi tashkilotiga bo‘ysundirib bo‘lmaydi.'));
            }
            if ($parentId && ! $scope->canAccessOrganization($this->user(), (int) $parentId)) {
                $validator->errors()->add('parent_id', __('Tanlangan ota tashkilot sizning doirangizda emas.'));
            }
            if (! $parentId && ! $this->user()->can('scope.all') && (! $current || $current->parent_id !== null)) {
                $validator->errors()->add('parent_id', __('Ota tashkilotni tanlang.'));
            }
        }];
    }
}
