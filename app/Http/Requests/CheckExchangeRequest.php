<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ArabicAttributes;
use App\Models\Check;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckExchangeRequest extends FormRequest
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
        if (is_string($this->input('amount'))) {
            $this->merge([
                'amount' => str_replace(',', '', $this->input('amount')),
            ]);
        }

        if ($this->input('mode') === 'full') {
            $check = $this->route('check');
            if ($check instanceof Check) {
                $this->merge(['amount' => $check->remainingAmount()]);
            }
        }

        foreach (['payer_signature', 'receiver_signature', 'accountant_signature'] as $field) {
            if ($this->input($field) === '' || $this->input($field) === null) {
                $this->merge([$field => null]);
            }
        }
    }

    public function attributes(): array
    {
        return array_merge($this->arabicAttributes(), [
            'amount' => 'المبلغ المسدد',
            'mode' => 'طريقة التسديد',
        ]);
    }

    public function rules(): array
    {
        $optional = (bool) $this->user()?->is_admin;
        $link = $this->input('payer_sign_mode') === 'link';
        $png = ['string', 'regex:/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/'];

        return [
            'mode' => ['required', Rule::in(['full', 'partial'])],
            'amount' => ['required_if:mode,partial', 'nullable', 'numeric', 'regex:/^\d+(\.\d{1,2})?$/'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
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
            $check = $this->route('check');
            if ($check instanceof Check && ! $validator->errors()->has('amount')) {
                $amount = bcadd((string) $this->input('amount'), '0', 2);
                $remaining = $check->remainingAmount();
                $partial = $this->input('mode') === 'partial';
                if (bccomp($amount, '0.01', 2) < 0) {
                    $validator->errors()->add('amount', 'المبلغ المسدد يجب أن يكون أكبر من صفر.');
                } elseif (bccomp($amount, $remaining, 2) === 1) {
                    $validator->errors()->add('amount', 'المبلغ المسدد أكبر من المتبقي على الشيك.');
                } elseif ($partial && bccomp($amount, $remaining, 2) === 0) {
                    $validator->errors()->add('amount', 'المبلغ المسدد يجب أن يكون أقل من المتبقي.');
                }
            }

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
            'mode.required' => 'اختر سدد بالكامل أو جزئي.',
            'mode.in' => 'اختر سدد بالكامل أو جزئي.',
            'amount.required_if' => 'المبلغ المسدد مطلوب.',
            'amount.required' => 'المبلغ المسدد مطلوب.',
            'amount.numeric' => 'المبلغ المسدد يجب أن يكون رقمًا.',
            'amount.regex' => 'المبلغ المسدد يجب أن يكون رقمًا بمنزلتين عشريتين كحد أقصى.',
            'payer_signature.required' => 'وقّع المستأجر هنا، أو اختر رابط للمستأجر.',
            'sign_duration.required' => 'اختر مدة رابط التوقيع.',
            'sign_until.required_if' => 'حدد تاريخ انتهاء الرابط.',
            'receiver_signature.required' => 'توقيع المستلم مطلوب.',
            'accountant_signature.required' => 'توقيع المحاسب مطلوب.',
        ];
    }
}
