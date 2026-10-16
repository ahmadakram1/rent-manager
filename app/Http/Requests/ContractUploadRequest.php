<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ArabicAttributes;
use Illuminate\Foundation\Http\FormRequest;

class ContractUploadRequest extends FormRequest
{
    use ArabicAttributes;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'contract' => ['required', 'file', 'mimes:pdf', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return [
            'contract.required' => 'اختر ملف العقد.',
            'contract.mimes' => 'الملف يجب أن يكون PDF.',
            'contract.max' => 'حجم الملف أكبر من 10 ميغابايت.',
        ];
    }
}
