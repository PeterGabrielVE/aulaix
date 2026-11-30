<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IssueSectionBatchRequest extends FormRequest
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
            'school_year_id' => ['required', 'integer', 'min:1'],
            'term' => ['nullable', 'integer', 'min:1', 'max:3'],
        ];
    }
}
