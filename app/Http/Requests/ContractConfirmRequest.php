<?php

namespace App\Http\Requests;

use App\Enums\Emirate;
use App\Enums\TenantKind;
use App\Enums\UnitKind;
use App\Http\Requests\Concerns\ArabicAttributes;
use App\Support\CheckBatch;
use App\Support\EmiratesId;
use App\Support\IdentityRules;
use App\Support\MoneyAmount;
use App\Support\Nationalities;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContractConfirmRequest extends FormRequest
{
    use ArabicAttributes {
        attributes as arabicAttributes;
    }

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $property = $this->input('property', []);
        $unit = $this->input('unit', []);
        $tenant = $this->input('tenant', []);
        if (is_array($property)) {
            foreach (['municipality', 'sector', 'property_number', 'plot_address', 'deed_number', 'deed_date', 'address'] as $field) {
                if (($property[$field] ?? null) === '') {
                    $property[$field] = null;
                }
            }
        }
        if (is_array($unit)) {
            foreach (['floor', 'premise_number', 'rooms', 'area_sqm', 'notes'] as $field) {
                if (($unit[$field] ?? null) === '') {
                    $unit[$field] = null;
                }
            }
        }
        if (is_array($tenant)) {
            if (($tenant['unified_number'] ?? null) === '') {
                $tenant['unified_number'] = null;
            }
            $formatted = EmiratesId::format($tenant['national_id'] ?? null);
            if ($formatted !== null) {
                $tenant['national_id'] = $formatted;
            }
        }
        $lease = $this->input('lease', []);
        if (is_array($lease) && array_key_exists('annual_rent', $lease)) {
            $lease['annual_rent'] = MoneyAmount::normalize($lease['annual_rent']);
        }
        $checks = $this->input('checks', []);
        if ($this->input('instrument') !== 'checks') {
            $checks = [];
        } elseif (is_array($checks)) {
            $checks = array_map(function ($check) {
                if (! is_array($check)) {
                    return $check;
                }
                $check['amount'] = MoneyAmount::normalize($check['amount'] ?? '');
                $check['number'] = trim((string) ($check['number'] ?? ''));

                return $check;
            }, $checks);
        }

        $this->merge([
            'property' => $property,
            'unit' => $unit,
            'tenant' => $tenant,
            'lease' => is_array($lease) ? $lease : $this->input('lease'),
            'instrument' => $this->input('instrument') === 'checks' ? 'checks' : 'later',
            'checks' => $checks,
        ]);
    }

    public function rules(): array
    {
        $person = $this->input('tenant.kind') === TenantKind::Person->value;

        return [
            'token' => ['required', 'uuid'],
            'tenant_choice' => ['required', Rule::in(['link', 'create'])],
            'tenant.name' => ['required', 'string', 'max:120'],
            'tenant.kind' => ['required', Rule::enum(TenantKind::class)],
            'tenant.phone' => ['required', 'string', 'max:30', IdentityRules::minDigits(10, 'رقم الهاتف يجب ألا يقل عن 10 أرقام.')],
            'tenant.email' => ['nullable', 'email', 'max:120'],
            'tenant.national_id' => $person
                ? ['required', 'string', 'max:40', IdentityRules::fifteenDigits('رقم الهوية يجب أن يكون 15 رقمًا.')]
                : ['nullable', 'string', 'max:40'],
            'tenant.nationality' => ['required', 'string', Rule::in(Nationalities::values())],
            'tenant.unified_number' => ['nullable', 'string', 'max:30'],
            'tenant.trade_name' => ['required_if:tenant.kind,company', 'nullable', 'string', 'max:120'],
            'tenant.license_number' => ['required_if:tenant.kind,company', 'nullable', 'string', 'max:30'],
            'tenant.notes' => ['nullable', 'string', 'max:1000'],
            'property.name' => ['required', 'string', 'max:120'],
            'property.kind' => ['required', 'string', 'exists:property_types,code'],
            'property.emirate' => ['required', Rule::enum(Emirate::class)],
            'property.city' => ['required', 'string', 'max:80'],
            'property.area' => ['required', 'string', 'max:80'],
            'property.municipality' => ['nullable', 'string', 'max:80'],
            'property.sector' => ['nullable', 'string', 'max:40'],
            'property.plot_number' => ['required', 'string', 'max:40'],
            'property.property_number' => ['nullable', 'string', 'max:40'],
            'property.plot_address' => ['nullable', 'string', 'max:40'],
            'property.deed_number' => ['nullable', 'string', 'max:40'],
            'property.deed_date' => ['nullable', 'date'],
            'property.address' => ['nullable', 'string', 'max:255'],
            'property.notes' => ['nullable', 'string', 'max:1000'],
            'unit.label' => ['required', 'string', 'max:120'],
            'unit.kind' => ['required', Rule::enum(UnitKind::class)],
            'unit.floor' => ['nullable', 'string', 'max:40'],
            'unit.premise_number' => ['nullable', 'string', 'max:20'],
            'unit.rooms' => ['nullable', 'integer', 'between:0,50'],
            'unit.area_sqm' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'unit.notes' => ['nullable', 'string', 'max:1000'],
            'lease.start_date' => ['required', 'date'],
            'lease.end_date' => ['required', 'date', 'after:lease.start_date'],
            'lease.annual_rent' => ['required', 'numeric', 'min:1', 'decimal:0,2'],
            'lease.payment_count' => ['required', 'integer', 'between:1,12'],
            'lease.monthly_rent' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'lease.due_day' => ['required', 'integer', 'between:1,28'],
            'lease.notes' => ['nullable', 'string', 'max:1000'],
            'instrument' => ['nullable', Rule::in(['later', 'checks'])],
            'checks' => ['exclude_unless:instrument,checks', 'required', 'array', 'max:12'],
            'checks.*.number' => ['exclude_unless:instrument,checks', 'required', 'string', 'max:40'],
            'checks.*.bank' => ['exclude_unless:instrument,checks', 'required', 'string', Rule::in(config('rent.banks'))],
            'checks.*.amount' => ['exclude_unless:instrument,checks', 'required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'checks.*.due_on' => ['exclude_unless:instrument,checks', 'required', 'date'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            if ($this->input('instrument') !== 'checks') {
                return;
            }

            $lease = $this->input('lease', []);
            CheckBatch::assert(
                $validator,
                $this->input('checks'),
                (string) (is_array($lease) ? ($lease['annual_rent'] ?? '0') : '0'),
                max(1, min(12, (int) (is_array($lease) ? ($lease['payment_count'] ?? 1) : 1))),
            );
        });
    }

    public function attributes(): array
    {
        return array_merge($this->arabicAttributes(), [
            'tenant.name' => 'اسم المستأجر',
            'tenant.kind' => 'نوع المستأجر',
            'tenant.phone' => 'هاتف المستأجر',
            'tenant.email' => 'بريد المستأجر',
            'tenant.national_id' => 'رقم الهوية',
            'tenant.trade_name' => 'الاسم التجاري',
            'tenant.license_number' => 'رقم الرخصة',
            'property.name' => 'اسم العقار',
            'property.kind' => 'نوع العقار',
            'property.emirate' => 'الإمارة',
            'property.city' => 'المدينة',
            'property.area' => 'المنطقة',
            'property.plot_number' => 'رقم القسيمة',
            'unit.label' => 'الوحدة',
            'unit.kind' => 'نوع الوحدة',
            'lease.start_date' => 'تاريخ البداية',
            'lease.end_date' => 'تاريخ النهاية',
            'lease.annual_rent' => 'الإيجار السنوي',
            'lease.payment_count' => 'عدد الدفعات',
            'lease.monthly_rent' => 'قيمة الدفعة',
            'lease.due_day' => 'يوم الاستحقاق',
            'tenant_choice' => 'ربط المستأجر',
        ]);
    }

    public function messages(): array
    {
        return [
            'tenant.name.required' => 'اسم المستأجر ناقص.',
            'tenant.national_id.required' => 'رقم الهوية مطلوب للشخص.',
            'tenant.phone.required' => 'رقم جوال المستأجر ناقص.',
            'tenant.trade_name.required_if' => 'الاسم التجاري مطلوب للشركة.',
            'tenant.license_number.required_if' => 'رقم الرخصة مطلوب للشركة.',
            'lease.end_date.after' => 'تاريخ النهاية يجب أن يكون بعد البداية.',
            'lease.monthly_rent.min' => 'قيمة الدفعة يجب أن تكون أكبر من صفر.',
            'lease.payment_count.between' => 'عدد الدفعات من ١ إلى ١٢.',
            'tenant.nationality.in' => 'اختر الجنسية من القائمة.',
        ];
    }
}
