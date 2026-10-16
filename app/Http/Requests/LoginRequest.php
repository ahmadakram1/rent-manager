<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ArabicAttributes;
use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    use ArabicAttributes;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }
}
