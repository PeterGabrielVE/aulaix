<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class JustifyAttendanceRecordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('gestionar-asistencia');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:1', 'max:300'],
        ];
    }
}
