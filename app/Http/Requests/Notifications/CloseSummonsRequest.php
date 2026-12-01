<?php

namespace App\Http\Requests\Notifications;

use Illuminate\Foundation\Http\FormRequest;

class CloseSummonsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'outcome' => ['required', 'string', 'in:attended,no_show'],
            'outcome_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
