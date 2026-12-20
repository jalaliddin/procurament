<?php

namespace App\Http\Requests\Procurement;

use App\Enums\StageStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StageUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('procurement_stage'));
    }

    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(StageStatus::class)],
            'started_at' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'planned_end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'actual_end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'responsible_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'comment' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'status' => 'holat',
            'started_at' => 'boshlangan sana',
            'planned_end_date' => 'rejalashtirilgan tugash sanasi',
            'actual_end_date' => 'haqiqiy tugash sanasi',
            'responsible_id' => 'mas’ul xodim',
            'comment' => 'izoh',
        ];
    }
}
