<?php

namespace App\Http\Requests\User;

use App\Models\Department;
use App\Models\User;
use App\Services\Access\DataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\Validator;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->route('user');

        return $user ? $this->user()->can('update', $user) : $this->user()->can('create', User::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge(['email' => mb_strtolower(trim((string) $this->input('email')))]);
        }
    }

    public function rules(): array
    {
        $user = $this->route('user');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'phone' => ['nullable', 'string', 'max:50'],
            'position' => ['nullable', 'string', 'max:255'],
            'organization_id' => ['required', 'integer', Rule::exists('organizations', 'id')->whereNull('deleted_at')],
            'department_id' => ['nullable', 'integer', Rule::exists('departments', 'id')->whereNull('deleted_at')],
            'include_descendants' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'password' => [$user ? 'nullable' : 'required', 'string', Password::defaults()],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', Rule::exists('roles', 'name')],
            'extra_organizations' => ['sometimes', 'array'],
            'extra_organizations.*.id' => ['required', 'integer', Rule::exists('organizations', 'id')->whereNull('deleted_at')],
            'extra_organizations.*.include_descendants' => ['sometimes', 'boolean'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $scope = app(DataScope::class);
            $actor = $this->user();
            $orgId = (int) $this->input('organization_id');
            if ($orgId && ! $scope->canAccessOrganization($actor, $orgId)) {
                $validator->errors()->add('organization_id', __('Tanlangan tashkilot sizning doirangizda emas.'));
            }
            if ($this->input('department_id')) {
                $dept = Department::find($this->input('department_id'));
                if ($dept && $dept->organization_id !== $orgId) {
                    $validator->errors()->add('department_id', __('Bo‘lim tanlangan tashkilotga tegishli emas.'));
                }
            }
            foreach ((array) $this->input('extra_organizations', []) as $i => $extra) {
                if (! empty($extra['id']) && ! $scope->canAccessOrganization($actor, (int) $extra['id'])) {
                    $validator->errors()->add("extra_organizations.{$i}.id", __('Tanlangan tashkilot sizning doirangizda emas.'));
                }
            }
        }];
    }
}
