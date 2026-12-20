<?php

namespace App\Http\Requests\Procurement;

use Illuminate\Foundation\Http\FormRequest;

/** Qabul qilish va mas’ulni almashtirish uchun umumiy forma. */
class AcceptAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('accept', $this->route('procurement_assignment'));
    }

    public function rules(): array
    {
        return [
            'responsible_id' => ['required', 'integer', 'exists:users,id'],
            'comment' => ['nullable', 'string', 'max:2000'],
            // Faqat qabul qilishda: SSC EDO xatini so‘rovga solishtirib chiqqanini tasdiqlaydi
            'letter_verified' => $this->is('api/v1/procurement-assignments/*/accept') ? ['accepted'] : ['prohibited'],
        ];
    }

    public function attributes(): array
    {
        return ['responsible_id' => 'mas’ul xodim', 'comment' => 'izoh'];
    }

    public function messages(): array
    {
        return ['letter_verified.accepted' => __('EDO xati so‘rovga mos kelishini tasdiqlang.')];
    }
}
