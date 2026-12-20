<?php

namespace App\Http\Requests\Reports;

use App\Enums\AssignmentStatus;
use App\Enums\PurchaseRequestStatus;
use App\Services\Reports\ReportFilters;
use App\Services\Reports\ReportService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Dashboard va hisobot filtrlari (scope servisda majburiy qo‘llanadi). */
class ReportFilterRequest extends FormRequest
{
    /** Hisobot marshrutida — aynan shu hisobotga ruxsat (403 validatsiyadan oldin). */
    public function authorize(): bool
    {
        $key = $this->route('key');

        return ! is_string($key) || app(ReportService::class)->find($key)->allows($this->user());
    }

    protected function prepareForValidation(): void
    {
        foreach (['status', 'assignment_status'] as $key) {
            if (is_string($this->input($key))) {
                $this->merge([$key => array_values(array_filter(explode(',', $this->input($key))))]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'ssc_organization_id' => ['nullable', 'integer', 'exists:organizations,id'],
            'status' => ['nullable', 'array', 'max:20'],
            'status.*' => ['string', Rule::enum(PurchaseRequestStatus::class)],
            'assignment_status' => ['nullable', 'array', 'max:10'],
            'assignment_status.*' => ['string', Rule::enum(AssignmentStatus::class)],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ];
    }

    public function filters(bool $defaultYear = true): ReportFilters
    {
        $data = $this->validated();
        // `year` umuman berilmasa — joriy yil; bo‘sh qiymat bilan berilsa — barcha yillar.
        if ($defaultYear && ! $this->has('year') && empty($data['date_from']) && empty($data['date_to'])) {
            $data['year'] = ReportFilters::currentYear();
        }

        return ReportFilters::fromArray($data);
    }
}
