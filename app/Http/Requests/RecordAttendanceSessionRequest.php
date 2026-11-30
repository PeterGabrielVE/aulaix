<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordAttendanceSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('registrar-asistencia')
            || (bool) $this->user()?->can('gestionar-asistencia');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'school_year_id' => ['required', 'integer', 'min:1'],
            'section_id' => ['required', 'integer', 'min:1'],
            'subject_id' => ['nullable', 'integer', 'min:1'],
            'occurred_on' => ['required', 'date_format:Y-m-d'],
            'correction_reason' => ['nullable', 'string', 'max:300'],
            'entries' => ['required', 'array', 'min:1', 'max:100'],
            'entries.*.student_id' => ['required', 'integer', 'min:1'],
            'entries.*.status' => ['required', 'string', Rule::in(['present', 'absent', 'late', 'justified'])],
            'entries.*.note' => ['nullable', 'string', 'max:300'],
        ];
    }
}
