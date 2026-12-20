<?php

namespace App\Http\Requests\Workflow;

use Illuminate\Foundation\Http\FormRequest;

/** Ruxsat WorkflowService ichida tekshiriladi (o‘tish permissioni + kontekst). */
class TransitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'comment' => ['nullable', 'string', 'max:5000'],
            'expected_status' => ['nullable', 'string', 'max:50'],
            'limit_override_reason' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array{comment: ?string, expected_status: ?string, limit_override_reason: ?string} */
    public function workflowInput(): array
    {
        return [
            'comment' => $this->input('comment'),
            'expected_status' => $this->input('expected_status'),
            'limit_override_reason' => $this->input('limit_override_reason'),
        ];
    }
}
