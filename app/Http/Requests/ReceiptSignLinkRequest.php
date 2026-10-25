<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ArabicAttributes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReceiptSignLinkRequest extends FormRequest
{
    use ArabicAttributes;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        $latest = now()->timezone('Asia/Dubai')->addDays(30)->toDateString();

        return [
            'duration' => ['required', Rule::in(['24h', '3d', '7d', 'until'])],
            'until' => ['required_if:duration,until', 'nullable', 'date', 'after_or_equal:today', 'before_or_equal:'.$latest],
        ];
    }

    public function messages(): array
    {
        return [
            'duration.required' => 'اختر مدة الرابط.',
            'duration.in' => 'مدة الرابط غير صالحة.',
            'until.required_if' => 'حدد تاريخ انتهاء الرابط.',
            'until.after_or_equal' => 'تاريخ الانتهاء لا يكون في الماضي.',
            'until.before_or_equal' => 'أطول مدة للرابط ٣٠ يومًا.',
        ];
    }
}
