<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReminderContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'channel' => ['required', Rule::in(['call', 'sms', 'whatsapp'])],
        ];
    }

    public function messages(): array
    {
        return [
            'channel.in' => 'طريقة التواصل غير معروفة.',
        ];
    }
}
