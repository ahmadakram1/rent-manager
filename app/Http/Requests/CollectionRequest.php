<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Http\Requests\Concerns\ArabicAttributes;
use App\Support\MoneyAmount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CollectionRequest extends FormRequest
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

        if (is_array($this->input('checks'))) {
            $checks = array_map(function ($check) {
                if (! is_array($check)) {
                    return $check;
                }

                $check['amount'] = MoneyAmount::normalize($check['amount'] ?? '');

                return $check;
            }, $this->input('checks'));

            $this->merge(['checks' => $checks]);
        }
    }

    public function rules(): array
    {
        $check = $this->input('method') === PaymentMethod::Check->value;
        $optional = (bool) $this->user()?->is_admin;
        $link = $this->input('payer_sign_mode') === 'link';
        $png = ['string', 'regex:/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/'];

        return [
            'lease_id' => ['required', 'integer', 'exists:leases,id'],
            'amount' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'checks' => [$check ? 'required' : 'nullable', 'array', 'max:12'],
            'checks.*.number' => [$check ? 'required' : 'nullable', 'string', 'max:40'],
            'checks.*.bank' => [$check ? 'required' : 'nullable', 'string', $check ? Rule::in(config('rent.banks')) : 'max:80'],
            'checks.*.amount' => [$check ? 'required' : 'nullable', 'numeric', 'min:0.01', 'decimal:0,2'],
            'checks.*.due_on' => [$check ? 'required' : 'nullable', 'date'],
            'payer_sign_mode' => ['nullable', Rule::in(['pad', 'link'])],
            'sign_duration' => [$link ? 'required' : 'nullable', Rule::in(['24h', '3d', '7d', 'until'])],
            'sign_until' => ['required_if:sign_duration,until', 'nullable', 'date', 'after_or_equal:today', 'before_or_equal:'.now()->timezone('Asia/Dubai')->addDays(30)->toDateString()],
            'payer_signature' => array_merge([$optional || $link ? 'nullable' : 'required'], $png),
            'receiver_signature' => array_merge(['required'], $png),
            'accountant_signature' => array_merge([$optional ? 'nullable' : 'required'], $png),
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            foreach (['payer_signature', 'receiver_signature', 'accountant_signature'] as $field) {
                $this->guardSignature($validator, $field);
            }

            if ($this->input('method') !== PaymentMethod::Check->value) {
                return;
            }

            $checks = $this->input('checks', []);
            if (! is_array($checks) || count($checks) < 1) {
                $validator->errors()->add('checks', 'أضف شيكًا واحدًا على الأقل.');

                return;
            }

            $total = bcadd((string) $this->input('amount'), '0', 2);
            $sum = '0.00';

            foreach ($checks as $check) {
                if (! is_array($check)) {
                    continue;
                }

                $sum = bcadd($sum, bcadd((string) ($check['amount'] ?? '0'), '0', 2), 2);
            }

            if (bccomp($sum, $total, 2) !== 0) {
                $validator->errors()->add('checks', 'مجموع الشيكات يجب أن يساوي مبلغ السند.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'payer_signature.regex' => 'توقيع المستأجر غير صالح.',
            'payer_signature.required' => 'وقّع المستأجر هنا، أو اختر رابط للمستأجر.',
            'sign_duration.required' => 'اختر مدة رابط التوقيع.',
            'sign_until.required_if' => 'حدد تاريخ انتهاء الرابط.',
            'receiver_signature.regex' => 'توقيع المستلم غير صالح.',
            'receiver_signature.required' => 'توقيع المستلم مطلوب.',
            'accountant_signature.regex' => 'توقيع المحاسب غير صالح.',
            'accountant_signature.required' => 'توقيع المحاسب مطلوب.',
        ];
    }

    private function guardSignature($validator, string $field): void
    {
        $signature = $this->input($field);
        if (! is_string($signature) || ! str_starts_with($signature, 'data:image/png;base64,')) {
            return;
        }

        $binary = base64_decode(substr($signature, 22), true);
        $info = $binary ? @getimagesizefromstring($binary) : false;

        if ($binary === false || strlen($binary) > 400000 || ! $info || ($info[2] ?? null) !== IMAGETYPE_PNG) {
            $validator->errors()->add($field, 'التوقيع غير صالح.');
        }
    }
}
