<?php

namespace App\Http\Requests;

use App\Enums\Emirate;
use App\Http\Requests\Concerns\ArabicAttributes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PropertyRequest extends FormRequest
{
    use ArabicAttributes;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if (! filled($this->input('address'))) {
            $this->merge(['address' => '']);
        }

        foreach (['municipality', 'sector', 'property_number', 'plot_address', 'deed_number', 'deed_date'] as $field) {
            if ($this->input($field) === '') {
                $this->merge([$field => null]);
            }
        }
    }

    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:120'],
            'emirate' => ['required', Rule::enum(Emirate::class)],
            'city' => ['required', 'string', 'max:80'],
            'area' => ['required', 'string', 'max:80'],
            'municipality' => ['nullable', 'string', 'max:80'],
            'sector' => ['nullable', 'string', 'max:40'],
            'plot_number' => ['required', 'string', 'max:40'],
            'property_number' => ['nullable', 'string', 'max:40'],
            'plot_address' => ['nullable', 'string', 'max:40'],
            'deed_number' => ['nullable', 'string', 'max:40'],
            'deed_date' => ['nullable', 'date'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];

        if ($this->isMethod('post')) {
            $rules['kind'] = ['required', 'string', 'exists:property_types,code'];
        }

        return $rules;
    }
}
