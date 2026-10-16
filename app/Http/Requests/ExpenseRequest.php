<?php

namespace App\Http\Requests;

use App\Enums\ExpenseCategory;
use App\Http\Requests\Concerns\ArabicAttributes;
use App\Support\MoneyAmount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ExpenseRequest extends FormRequest
{
    use ArabicAttributes;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $other = $this->input('category') === ExpenseCategory::Other->value;

        $this->merge([
            'amount' => MoneyAmount::normalize($this->input('amount')),
            'category_detail' => $other ? trim((string) $this->input('category_detail')) : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'property_id' => ['required', 'integer', 'exists:properties,id'],
            'category' => ['required', Rule::enum(ExpenseCategory::class)],
            'category_detail' => ['required_if:category,other', 'nullable', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:160'],
            'payee' => ['nullable', 'string', 'max:120'],
            'amount' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'spent_on' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:8192'],
        ];
    }
}
