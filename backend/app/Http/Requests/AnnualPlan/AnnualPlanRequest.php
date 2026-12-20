<?php

namespace App\Http\Requests\AnnualPlan;

use App\Models\AnnualPlan;
use App\Models\Department;
use App\Services\Access\DataScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class AnnualPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        $plan = $this->route('annual_plan');

        return $plan instanceof AnnualPlan
            ? $this->user()->can('update', $plan)
            : $this->user()->can('create', AnnualPlan::class);
    }

    protected function prepareForValidation(): void
    {
        if (! $this->route('annual_plan') && ! $this->filled('department_id')) {
            $this->merge(['department_id' => $this->user()->department_id]);
        }
    }

    public function rules(): array
    {
        if ($this->route('annual_plan')) {
            return ['title' => ['required', 'string', 'max:255']];
        }

        return [
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'title' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return ['department_id.required' => __('Bo‘limni tanlang (foydalanuvchiga bo‘lim biriktirilmagan).')];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($this->route('annual_plan') || $validator->errors()->has('department_id')) {
                return;
            }
            $department = Department::query()->find($this->integer('department_id'));
            if (! $department || ! $department->is_active
                || ! app(DataScope::class)->canAccessDepartment($this->user(), $department->organization_id, $department->id)) {
                $validator->errors()->add('department_id', __('Bu bo‘lim uchun talabnoma yaratishga ruxsat yo‘q.'));
            }
        }];
    }
}
