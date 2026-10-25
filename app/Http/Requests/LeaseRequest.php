<?php

namespace App\Http\Requests;

use App\Enums\TenantKind;
use App\Http\Requests\Concerns\ArabicAttributes;
use App\Support\CheckBatch;
use App\Support\EmiratesId;
use App\Support\IdentityRules;
use App\Support\MoneyAmount;
use App\Support\Nationalities;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LeaseRequest extends FormRequest
{
    use ArabicAttributes;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('contract_number')) {
            $contract = trim((string) $this->input('contract_number'));
            $this->merge(['contract_number' => $contract === '' ? null : $contract]);
        }

        if ($this->isMethod('POST') && ! $this->filled('tenant_mode')) {
            $this->merge(['tenant_mode' => 'existing']);
        }

        if ($this->input('tenant_mode') === 'new') {
            $this->merge(['tenant_id' => null]);
            $tenant = $this->input('tenant');
            if (is_array($tenant)) {
                $formatted = EmiratesId::format($tenant['national_id'] ?? null);
                if ($formatted !== null) {
                    $tenant['national_id'] = $formatted;
                }
                $this->merge(['tenant' => $tenant]);
            }
        } elseif ($this->input('tenant_id') === '') {
            $this->merge(['tenant_id' => null]);
        }

        if ($this->has('annual_rent')) {
            $this->merge([
                'annual_rent' => MoneyAmount::normalize($this->input('annual_rent')),
            ]);
        }

        if ($this->input('instrument') !== 'checks') {
            $this->merge(['instrument' => 'later', 'checks' => []]);
        } elseif (is_array($this->input('checks'))) {
            $checks = array_map(function ($check) {
                if (! is_array($check)) {
                    return $check;
                }
                $check['amount'] = MoneyAmount::normalize($check['amount'] ?? '');
                $check['number'] = trim((string) ($check['number'] ?? ''));

                return $check;
            }, $this->input('checks'));
            $this->merge(['checks' => $checks]);
        }
    }

    public function rules(): array
    {
        $creating = $this->isMethod('POST');
        $newTenant = $creating && $this->input('tenant_mode') === 'new';

        return [
            'contract_number' => ['nullable', 'string', 'max:40'],
            'tenant_phone' => $creating
                ? ['exclude']
                : ['required', 'string', 'max:30', IdentityRules::minDigits(10, 'رقم الهاتف يجب ألا يقل عن 10 أرقام.')],
            'tenant_mode' => [$creating ? 'required' : 'exclude', Rule::in(['existing', 'new'])],
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'tenant_id' => [$newTenant ? 'nullable' : 'required', 'integer', 'exists:tenants,id'],
            ...($newTenant ? $this->newTenantRules() : []),
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'annual_rent' => ['required', 'numeric', 'min:1', 'decimal:0,2'],
            'payment_count' => ['required', 'integer', 'between:1,12'],
            'due_day' => ['required', 'integer', 'between:1,28'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'instrument' => ['required', Rule::in(['later', 'checks'])],
            'checks' => ['exclude_unless:instrument,checks', 'required', 'array', 'max:12'],
            'checks.*.number' => ['exclude_unless:instrument,checks', 'required', 'string', 'max:40'],
            'checks.*.bank' => ['exclude_unless:instrument,checks', 'required', 'string', Rule::in(config('rent.banks'))],
            'checks.*.amount' => ['exclude_unless:instrument,checks', 'required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'checks.*.due_on' => ['exclude_unless:instrument,checks', 'required', 'date'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function newTenantRules(): array
    {
        $person = $this->input('tenant.kind') === TenantKind::Person->value;

        return [
            'tenant.name' => ['required', 'string', 'max:120'],
            'tenant.kind' => ['required', Rule::enum(TenantKind::class)],
            'tenant.phone' => ['required', 'string', 'max:30', IdentityRules::minDigits(10, 'رقم الهاتف يجب ألا يقل عن 10 أرقام.')],
            'tenant.email' => ['nullable', 'email', 'max:120'],
            'tenant.trade_name' => ['required_if:tenant.kind,company', 'nullable', 'string', 'max:120'],
            'tenant.license_number' => ['required_if:tenant.kind,company', 'nullable', 'string', 'max:30'],
            'tenant.national_id' => $person
                ? ['required', 'string', 'max:40', IdentityRules::fifteenDigits('رقم الهوية يجب أن يكون 15 رقمًا.')]
                : ['nullable', 'string', 'max:40'],
            'tenant.nationality' => ['required', 'string', Rule::in(Nationalities::values())],
            'tenant.unified_number' => ['nullable', 'string', 'max:30'],
            'tenant.notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'tenant.nationality.in' => 'اختر الجنسية من القائمة.',
            'tenant.national_id.required' => 'رقم الهوية مطلوب للشخص.',
            'tenant.phone.required' => 'رقم الهاتف مطلوب.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->input('instrument') !== 'checks') {
                return;
            }

            CheckBatch::assert(
                $validator,
                $this->input('checks'),
                (string) $this->input('annual_rent'),
                max(1, min(12, $this->integer('payment_count'))),
            );
        });
    }
}
