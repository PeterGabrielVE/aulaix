<?php

namespace App\Http\Requests\Notifications;

use Illuminate\Foundation\Http\FormRequest;

class RescheduleSummonsRequest extends FormRequest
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
            'scheduled_at' => ['required', 'date'],
            'location' => ['nullable', 'string', 'max:150'],
            'reason' => ['required', 'string', 'max:300'],
        ];
    }
}
