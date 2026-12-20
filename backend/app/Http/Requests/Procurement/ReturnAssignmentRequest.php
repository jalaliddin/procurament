<?php

namespace App\Http\Requests\Procurement;

use Illuminate\Foundation\Http\FormRequest;

/** SSC topshiriqni EDO xatidagi nomuvofiqlik sababi bilan bo‘limga qaytaradi. */
class ReturnAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('accept', $this->route('procurement_assignment'));
    }

    public function rules(): array
    {
        return ['comment' => ['required', 'string', 'max:2000']];
    }

    public function attributes(): array
    {
        return ['comment' => 'izoh'];
    }
}
