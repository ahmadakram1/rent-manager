<?php

namespace App\Http\Requests;

use App\Enums\TenantKind;
use App\Http\Requests\Concerns\ArabicAttributes;
use App\Support\EmiratesId;
use App\Support\IdentityRules;
use App\Support\Nationalities;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TenantRequest extends FormRequest
{
    use ArabicAttributes;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $formatted = EmiratesId::format($this->input('national_id'));
        if ($formatted !== null) {
            $this->merge(['national_id' => $formatted]);
        }
    }

    public function rules(): array
    {
        $person = $this->input('kind') === TenantKind::Person->value;

        return [
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::enum(TenantKind::class)],
            'phone' => ['required', 'string', 'max:30', IdentityRules::minDigits(10, 'رقم الهاتف يجب ألا يقل عن 10 أرقام.')],
            'email' => ['nullable', 'email', 'max:120'],
            'trade_name' => ['required_if:kind,company', 'nullable', 'string', 'max:120'],
            'license_number' => ['required_if:kind,company', 'nullable', 'string', 'max:30'],
            'national_id' => $person
                ? ['required', 'string', 'max:40', IdentityRules::fifteenDigits('رقم الهوية يجب أن يكون 15 رقمًا.')]
                : ['nullable', 'string', 'max:40'],
            'nationality' => ['required', 'string', Rule::in(Nationalities::values())],
            'unified_number' => ['nullable', 'string', 'max:30'],
            'documents' => ['nullable', 'array', 'max:12'],
            'documents.*.title' => ['required_with:documents.*.file', 'nullable', 'string', 'max:40'],
            'documents.*.file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:8192'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'nationality.in' => 'اختر الجنسية من القائمة.',
            'national_id.required' => 'رقم الهوية مطلوب للشخص.',
            'phone.required' => 'رقم الهاتف مطلوب.',
        ];
    }
}
