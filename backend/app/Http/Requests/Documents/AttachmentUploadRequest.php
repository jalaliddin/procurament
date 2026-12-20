<?php

namespace App\Http\Requests\Documents;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Ruxsat controller’da (obyekt policy’si orqali) tekshiriladi. */
class AttachmentUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isReplace = $this->route('attachment') !== null;

        return [
            'file' => [
                'required', 'file',
                'mimes:'.implode(',', config('procurement.attachments.mimes')),
                'extensions:'.implode(',', config('procurement.attachments.mimes')),
                'max:'.config('procurement.attachments.max_kb'),
            ],
            'document_type' => [$isReplace ? 'prohibited' : 'required', Rule::in(array_diff(array_keys(config('procurement.attachments.document_types')), config('procurement.attachments.system_types', [])))],
            'title' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'file.mimes' => __('Ruxsat etilgan fayl turlari: :types', ['types' => implode(', ', config('procurement.attachments.mimes'))]),
            'file.extensions' => __('Ruxsat etilgan fayl turlari: :types', ['types' => implode(', ', config('procurement.attachments.mimes'))]),
            'file.max' => __('Fayl hajmi :max MB dan oshmasligi kerak.', ['max' => (int) (config('procurement.attachments.max_kb') / 1024)]),
        ];
    }
}
