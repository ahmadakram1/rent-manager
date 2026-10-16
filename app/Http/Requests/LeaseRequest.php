<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ArabicAttributes;
use App\Support\CheckBatch;
use App\Support\MoneyAmount;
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
        return [
            'unit_id' => ['required', 'integer', 'exists:units,id'],
            'tenant_id' => ['required', 'integer', 'exists:tenants,id'],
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
