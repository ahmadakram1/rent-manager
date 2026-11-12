<?php

namespace App\Services;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorService
{
    public function __construct(private Google2FA $google2fa) {}

    public function enabled(User $user): bool
    {
        return filled($user->two_factor_secret) && $user->two_factor_confirmed_at !== null;
    }

    public function makeSecret(): string
    {
        return $this->google2fa->generateSecretKey();
    }

    public function qrSvg(string $username, string $secret): string
    {
        $url = $this->google2fa->getQRCodeUrl(config('app.name'), $username, $secret);
        $writer = new Writer(new ImageRenderer(
            new RendererStyle(220, 0),
            new SvgImageBackEnd,
        ));

        return $writer->writeString($url);
    }

    public function verify(string $secret, string $code): bool
    {
        $code = preg_replace('/\D+/', '', $code) ?? '';
        if (strlen($code) !== 6) {
            return false;
        }

        return $this->google2fa->verifyKey($secret, $code, 1) === true;
    }

    public function confirm(User $user, string $secret): array
    {
        $codes = $this->plainRecoveryCodes();
        $user->forceFill([
            'two_factor_secret' => Crypt::encryptString($secret),
            'two_factor_recovery_codes' => Crypt::encryptString(json_encode(array_map(
                fn (string $code) => Hash::make($code),
                $codes,
            ))),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
    }

    public function decryptSecret(User $user): ?string
    {
        if (! filled($user->two_factor_secret)) {
            return null;
        }

        return Crypt::decryptString($user->two_factor_secret);
    }

    public function consumeRecoveryCode(User $user, string $code): bool
    {
        $code = strtoupper(trim($code));
        if ($code === '' || ! filled($user->two_factor_recovery_codes)) {
            return false;
        }

        $hashed = json_decode(Crypt::decryptString($user->two_factor_recovery_codes), true);
        if (! is_array($hashed)) {
            return false;
        }

        foreach ($hashed as $index => $hash) {
            if (is_string($hash) && Hash::check($code, $hash)) {
                unset($hashed[$index]);
                $user->forceFill([
                    'two_factor_recovery_codes' => Crypt::encryptString(json_encode(array_values($hashed))),
                ])->save();

                return true;
            }
        }

        return false;
    }

    /**
     * @return array<int, string>
     */
    private function plainRecoveryCodes(): array
    {
        return collect(range(1, 8))
            ->map(fn () => strtoupper(Str::random(4).'-'.Str::random(4)))
            ->all();
    }
}
