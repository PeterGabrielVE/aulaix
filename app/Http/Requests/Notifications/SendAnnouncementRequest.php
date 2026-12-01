<?php

namespace App\Http\Requests\Notifications;

use Illuminate\Foundation\Http\FormRequest;

class SendAnnouncementRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:2000'],
            'audience_type' => ['required', 'string', 'in:institution,level,grade,section'],
            'target_roles' => ['required', 'string', 'in:guardians,teachers,both'],
            'audience_level' => ['nullable', 'string', 'in:inicial,primaria,media_general'],
            'audience_grade' => ['nullable', 'string', 'max:40'],
            'audience_section_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
