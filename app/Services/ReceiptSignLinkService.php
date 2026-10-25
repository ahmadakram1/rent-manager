<?php

namespace App\Services;

use App\Models\Receipt;
use App\Models\ReceiptSignLink;
use App\Models\User;
use App\Support\PhoneNumber;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ReceiptSignLinkService
{
    public function issue(Receipt $receipt, User $user, string $duration, ?string $until): ReceiptSignLink
    {
        if (filled($receipt->payer_signature_path)) {
            throw ValidationException::withMessages([
                'duration' => 'المستأجر وقّع هذا السند.',
            ]);
        }

        $expires = $this->expiresAt($duration, $until);
        $token = bin2hex(random_bytes(32));

        return DB::transaction(function () use ($receipt, $user, $expires, $token) {
            ReceiptSignLink::query()
                ->where('receipt_id', $receipt->id)
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            return ReceiptSignLink::query()->create([
                'receipt_id' => $receipt->id,
                'token' => $token,
                'expires_at' => $expires,
                'created_by' => $user->id,
            ]);
        });
    }

    public function sign(ReceiptSignLink $link, string $binary): void
    {
        DB::transaction(function () use ($link, $binary) {
            $locked = ReceiptSignLink::query()->whereKey($link->id)->lockForUpdate()->first();
            if ($locked === null || ! $locked->isOpen()) {
                throw ValidationException::withMessages([
                    'signature' => 'هذا الرابط لم يعد صالحًا.',
                ]);
            }

            $receipt = Receipt::query()->whereKey($locked->receipt_id)->lockForUpdate()->first();
            if ($receipt === null || filled($receipt->payer_signature_path)) {
                $locked->update(['used_at' => now()]);

                throw ValidationException::withMessages([
                    'signature' => 'وُقّع هذا السند مسبقًا.',
                ]);
            }

            $this->storePayerSignature($receipt, $binary);
            $locked->update(['used_at' => now()]);
        });
    }

    public function signInPerson(Receipt $receipt, string $binary): void
    {
        DB::transaction(function () use ($receipt, $binary) {
            $locked = Receipt::query()->whereKey($receipt->id)->lockForUpdate()->first();
            if ($locked === null || filled($locked->payer_signature_path)) {
                throw ValidationException::withMessages([
                    'signature' => 'وُقّع هذا السند مسبقًا.',
                ]);
            }

            $this->storePayerSignature($locked, $binary);
            ReceiptSignLink::query()
                ->where('receipt_id', $locked->id)
                ->whereNull('used_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        });
    }

    private function storePayerSignature(Receipt $receipt, string $binary): void
    {
        $path = 'signatures/receipt-'.$receipt->id.'-payer.png';
        Storage::disk('local')->put($path, $binary);
        $receipt->update(['payer_signature_path' => $path]);
    }

    /**
     * @return array<string, mixed>
     */
    public function staffState(Receipt $receipt, bool $localHost): array
    {
        $link = $receipt->signLinks()->latest('id')->first();
        $phone = $this->phone($receipt);
        $pending = $link && $link->isOpen() ? $link : null;
        $url = $pending ? url('/sign/'.$pending->token) : null;

        $status = 'missing';
        if (filled($receipt->payer_signature_path)) {
            $status = 'signed';
        } elseif ($pending) {
            $status = 'pending';
        } elseif ($link && $link->used_at === null && $link->revoked_at === null && $link->expires_at->isPast()) {
            $status = 'expired';
        }

        return [
            'status' => $status,
            'expires_at' => $pending?->expires_at->timezone('Asia/Dubai')->format('Y-m-d H:i'),
            'signed_at' => $status === 'signed'
                ? $link?->used_at?->timezone('Asia/Dubai')->format('Y-m-d H:i')
                : null,
            'url' => $url,
            'whatsapp_url' => $url && $phone ? $this->whatsappUrl($receipt, $phone, $url, $pending->expires_at) : null,
            'local' => $localHost && $url !== null,
        ];
    }

    /**
     * @return array{state: string, receipt: ?array<string, string>, expires_at: ?string}
     */
    public function publicState(ReceiptSignLink $link): array
    {
        $link->loadMissing('receipt');
        $receipt = $link->receipt;

        if ($link->revoked_at !== null) {
            return ['state' => 'closed', 'receipt' => null, 'expires_at' => null];
        }

        if ($link->used_at !== null || filled($receipt->payer_signature_path)) {
            return [
                'state' => 'used',
                'receipt' => $this->publicReceipt($receipt),
                'expires_at' => null,
            ];
        }

        if ($link->expires_at->isPast()) {
            return [
                'state' => 'expired',
                'receipt' => $this->publicReceipt($receipt),
                'expires_at' => $link->expires_at->timezone('Asia/Dubai')->format('Y-m-d H:i'),
            ];
        }

        return [
            'state' => 'open',
            'receipt' => $this->publicReceipt($receipt),
            'expires_at' => $link->expires_at->timezone('Asia/Dubai')->format('Y-m-d H:i'),
        ];
    }

    private function expiresAt(string $duration, ?string $until): CarbonInterface
    {
        $now = now()->timezone('Asia/Dubai');

        return match ($duration) {
            '24h' => $now->copy()->addHours(24),
            '3d' => $now->copy()->addDays(3),
            '7d' => $now->copy()->addDays(7),
            default => Carbon::parse($until, 'Asia/Dubai')->endOfDay(),
        };
    }

    private function phone(Receipt $receipt): ?string
    {
        $receipt->loadMissing('payment.tenant', 'deposit.tenant');

        return PhoneNumber::whatsapp(
            $receipt->payment?->tenant?->phone ?? $receipt->deposit?->tenant?->phone,
        );
    }

    private function whatsappUrl(Receipt $receipt, string $digits, string $url, CarbonInterface $expires): string
    {
        $when = $expires->timezone('Asia/Dubai')->format('Y-m-d H:i');
        $text = 'سند رقم '.$receipt->formattedNumber()
            .' بمبلغ '.$receipt->amount.' درهم.'
            ."\n".'للتوقيع افتح الرابط قبل '.$when.':'
            ."\n".$url;

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($text);
    }

    /**
     * @return array<string, string>
     */
    private function publicReceipt(Receipt $receipt): array
    {
        $refund = ($receipt->kind ?: 'collection') === 'refund';

        return [
            'title' => $refund ? 'سند إرجاع تأمين' : 'سند قبض',
            'number' => $receipt->formattedNumber(),
            'amount' => (string) $receipt->amount,
            'issued_on' => $receipt->issued_on->toDateString(),
            'payer_name' => $receipt->payer_name,
            'property_name' => $receipt->property_name,
            'unit_label' => $receipt->unit_label,
            'method_label' => $receipt->method_label,
            'coverage' => $receipt->displayCoverage(),
        ];
    }
}
