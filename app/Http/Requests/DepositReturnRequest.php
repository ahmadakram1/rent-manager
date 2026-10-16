<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ArabicAttributes;
use App\Support\MoneyAmount;
use Illuminate\Foundation\Http\FormRequest;

class DepositReturnRequest extends FormRequest
{
    use ArabicAttributes;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('amount')) {
            $this->merge([
                'amount' => MoneyAmount::normalize($this->input('amount')),
            ]);
        }

        foreach (['payer_signature', 'receiver_signature', 'accountant_signature'] as $field) {
            if ($this->input($field) === '' || $this->input($field) === null) {
                $this->merge([$field => null]);
            }
        }
    }

    public function rules(): array
    {
        $optional = (bool) $this->user()?->is_admin;
        $png = ['string', 'regex:/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/'];

        return [
            'amount' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'payer_signature' => array_merge(['required'], $png),
            'receiver_signature' => array_merge(['required'], $png),
            'accountant_signature' => array_merge([$optional ? 'nullable' : 'required'], $png),
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            foreach (['payer_signature', 'receiver_signature', 'accountant_signature'] as $field) {
                $signature = $this->input($field);
                if (! is_string($signature) || ! str_starts_with($signature, 'data:image/png;base64,')) {
                    continue;
                }

                $binary = base64_decode(substr($signature, 22), true);
                $info = $binary ? @getimagesizefromstring($binary) : false;

                if ($binary === false || strlen($binary) > 400000 || ! $info || ($info[2] ?? null) !== IMAGETYPE_PNG) {
                    $validator->errors()->add($field, 'التوقيع غير صالح.');
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'amount.min' => 'المبلغ يجب أن يكون أكبر من صفر.',
            'payer_signature.required' => 'توقيع المستأجر مطلوب، فهو يقرّ باستلام المبلغ.',
            'payer_signature.regex' => 'توقيع المستأجر غير صالح.',
            'receiver_signature.required' => 'توقيع المسلّم مطلوب.',
            'receiver_signature.regex' => 'توقيع المسلّم غير صالح.',
            'accountant_signature.required' => 'توقيع المحاسب مطلوب.',
            'accountant_signature.regex' => 'توقيع المحاسب غير صالح.',
        ];
    }
}
