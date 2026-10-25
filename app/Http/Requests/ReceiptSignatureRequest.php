<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReceiptSignatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'signature' => ['required', 'string', 'regex:/^data:image\/png;base64,[A-Za-z0-9+\/=]+$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'signature.required' => 'ارسم التوقيع أو ارفع صورته.',
            'signature.regex' => 'التوقيع غير صالح.',
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $signature = $this->input('signature');
            if (! is_string($signature) || ! str_starts_with($signature, 'data:image/png;base64,')) {
                return;
            }

            $binary = base64_decode(substr($signature, 22), true);
            $info = $binary ? @getimagesizefromstring($binary) : false;

            if ($binary === false || strlen($binary) > 400000 || ! $info || ($info[2] ?? null) !== IMAGETYPE_PNG) {
                $validator->errors()->add('signature', 'التوقيع غير صالح.');
            }
        });
    }

    public function binary(): string
    {
        $binary = base64_decode(substr((string) $this->input('signature'), 22), true);

        return $binary === false ? '' : $binary;
    }
}
