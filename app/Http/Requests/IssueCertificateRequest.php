<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IssueCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'string', 'max:40'],
            'school_year_id' => ['nullable', 'integer', 'min:1'],
            'validity_days' => ['nullable', 'integer'],
            'observation' => ['nullable', 'string'],
            'graduation_only' => ['nullable', 'boolean'],
        ];
    }
}
