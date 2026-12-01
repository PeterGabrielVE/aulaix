<?php

namespace App\Http\Requests\Notifications;

use Illuminate\Foundation\Http\FormRequest;

class CreateSummonsRequest extends FormRequest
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
            'student_id' => ['required', 'integer', 'min:1'],
            'scheduled_at' => ['required', 'date'],
            'location' => ['required', 'string', 'max:150'],
            'reason_category' => ['required', 'string', 'in:academic,attendance,conduct,administrative,other'],
            'detail' => ['required', 'string', 'max:500'],
        ];
    }
}
