<?php

namespace App\Http\Requests;

use App\Enums\UnitKind;
use App\Http\Requests\Concerns\ArabicAttributes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UnitRequest extends FormRequest
{
    use ArabicAttributes;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        foreach (['premise_number', 'rooms', 'area_sqm', 'floor'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'property_id' => ['required', 'integer', 'exists:properties,id'],
            'label' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::enum(UnitKind::class)],
            'floor' => ['nullable', 'string', 'max:40'],
            'premise_number' => ['nullable', 'string', 'max:20'],
            'rooms' => ['nullable', 'integer', 'between:0,50'],
            'area_sqm' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
