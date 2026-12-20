<?php

namespace App\Http\Requests\PurchaseRequest;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * «EDO xati bilan SSCga yuborish» (multipart). Ruxsat WorkflowService ichida tekshiriladi.
 * Jami hajm chegarasi nginx `client_max_body_size 26m` va PHP `post_max_size 26M` dan kichik.
 */
class SendToSscRequest extends FormRequest
{
    public const MAX_FILES = 10;

    public const MAX_TOTAL_KB = 25600;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $mimes = implode(',', config('procurement.attachments.mimes'));

        return [
            'files' => ['required', 'array', 'min:1', 'max:'.self::MAX_FILES, function (string $attribute, mixed $value, Closure $fail) {
                $total = collect(is_array($value) ? $value : [])->sum(fn ($file) => $file instanceof UploadedFile ? (int) $file->getSize() : 0);
                if ($total > self::MAX_TOTAL_KB * 1024) {
                    $fail(__('EDO fayllarining jami hajmi 25 MB dan oshmasligi kerak.'));
                }
            }],
            'files.*' => ['required', 'file', 'mimes:'.$mimes, 'extensions:'.$mimes, 'max:'.config('procurement.attachments.max_kb')],
            'letter_number' => ['required', 'string', 'max:100'],
            'letter_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.today('Asia/Tashkent')->toDateString()],
            'comment' => ['nullable', 'string', 'max:2000'],
            'expected_status' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        $types = implode(', ', config('procurement.attachments.mimes'));

        return [
            'files.required' => __('EDO xati faylini ilova qiling (xatning o‘zi va ilovalari).'),
            'files.min' => __('EDO xati faylini ilova qiling (xatning o‘zi va ilovalari).'),
            'files.max' => __('Ko‘pi bilan :max ta fayl ilova qilish mumkin.'),
            'files.*.mimes' => __('Ruxsat etilgan fayl turlari: :types', ['types' => $types]),
            'files.*.extensions' => __('Ruxsat etilgan fayl turlari: :types', ['types' => $types]),
            'files.*.max' => __('Fayl hajmi :max MB dan oshmasligi kerak.', ['max' => (int) (config('procurement.attachments.max_kb') / 1024)]),
            'letter_number.required' => __('EDO xati raqamini kiriting.'),
            'letter_date.required' => __('EDO xati sanasini kiriting.'),
            'letter_date.before_or_equal' => __('EDO xati sanasi bugungi kundan keyin bo‘lishi mumkin emas.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'files' => __('EDO xati fayllari'),
            'files.*' => __('fayl'),
            'letter_number' => __('xat raqami'),
            'letter_date' => __('xat sanasi'),
            'comment' => __('izoh'),
        ];
    }

    /** @return array{comment: ?string, expected_status: ?string, edo_files: array<int, UploadedFile>, letter_number: string, letter_date: string} */
    public function workflowInput(): array
    {
        return [
            'comment' => $this->input('comment'),
            'expected_status' => $this->input('expected_status'),
            'edo_files' => $this->file('files', []),
            'letter_number' => $this->input('letter_number'),
            'letter_date' => $this->input('letter_date'),
        ];
    }
}
