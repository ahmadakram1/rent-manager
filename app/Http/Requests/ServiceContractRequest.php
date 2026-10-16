<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ArabicAttributes;
use App\Support\MoneyAmount;
use Illuminate\Foundation\Http\FormRequest;

class ServiceContractRequest extends FormRequest
{
    use ArabicAttributes;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->input('annual_fee') === '') {
            $this->merge(['annual_fee' => null]);
        } elseif ($this->has('annual_fee')) {
            $this->merge([
                'annual_fee' => MoneyAmount::normalize($this->input('annual_fee')),
            ]);
        }

        if ($this->input('payment_due_on') === '') {
            $this->merge(['payment_due_on' => null]);
        }
    }

    public function rules(): array
    {
        return [
            'property_id' => ['required', 'integer', 'exists:properties,id'],
            'title' => ['required', 'string', 'max:160'],
            'provider_name' => ['required', 'string', 'max:160'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'annual_fee' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:8192'],
            'payment_due_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
