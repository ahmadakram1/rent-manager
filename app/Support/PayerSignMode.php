<?php

namespace App\Support;

use App\Models\Receipt;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\ReceiptSignLinkService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PayerSignMode
{
    public static function requested(Request $request): bool
    {
        return $request->input('payer_sign_mode') === 'link';
    }

    public static function afterIssue(Request $request, Receipt $receipt, User $user, ReceiptSignLinkService $links): void
    {
        if (! self::requested($request) || filled($receipt->payer_signature_path)) {
            return;
        }

        $latest = now()->timezone('Asia/Dubai')->addDays(30)->toDateString();
        $validator = Validator::make(
            [
                'duration' => $request->input('sign_duration', '24h'),
                'until' => $request->input('sign_until'),
            ],
            [
                'duration' => ['required', Rule::in(['24h', '3d', '7d', 'until'])],
                'until' => ['required_if:duration,until', 'nullable', 'date', 'after_or_equal:today', 'before_or_equal:'.$latest],
            ],
            [
                'duration.required' => 'اختر مدة الرابط.',
                'duration.in' => 'مدة الرابط غير صالحة.',
                'until.required_if' => 'حدد تاريخ انتهاء الرابط.',
                'until.after_or_equal' => 'تاريخ الانتهاء لا يكون في الماضي.',
                'until.before_or_equal' => 'أطول مدة للرابط 30 يومًا.',
            ],
        );

        if ($validator->fails()) {
            throw ValidationException::withMessages($validator->errors()->toArray());
        }

        $link = $links->issue(
            $receipt,
            $user,
            (string) $validator->validated()['duration'],
            $validator->validated()['until'] ?? null,
        );
        ActivityLogger::record(
            'created',
            'receipt-sign-link',
            'أُنشئ رابط توقيع لسند '.$receipt->formattedNumber().' حتى '.$link->expires_at->timezone('Asia/Dubai')->format('Y-m-d H:i').'.',
        );
    }
}
