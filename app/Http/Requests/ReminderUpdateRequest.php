<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ArabicAttributes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReminderUpdateRequest extends FormRequest
{
    use ArabicAttributes;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'reminder_on' => ['required', 'date'],
            'priority' => ['required', Rule::in(['high', 'normal', 'low'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'reminder_on' => 'تاريخ التذكير',
            'priority' => 'الأولوية',
            'notes' => 'ملاحظة',
        ];
    }
}
