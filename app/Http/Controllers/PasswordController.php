<?php

namespace App\Http\Controllers;

use App\Http\Requests\PasswordRequest;
use App\Services\ActivityLogger;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    public function edit(Request $request, TwoFactorService $twoFactor): Response
    {
        $user = $request->user();
        $setupSecret = $request->session()->get('two_factor.setup_secret');

        return Inertia::render('Password/Edit', [
            'can_change_password' => (bool) $user->is_admin,
            'two_factor_enabled' => $twoFactor->enabled($user),
            'setup' => is_string($setupSecret) ? [
                'secret' => $setupSecret,
                'qr' => $twoFactor->qrSvg($user->username, $setupSecret),
            ] : null,
            'recovery_codes' => $request->session()->get('two_factor.recovery_codes'),
        ]);
    }

    public function update(PasswordRequest $request): RedirectResponse
    {
        abort_unless($request->user()?->is_admin, 403);

        $user = $request->user();
        $user->update([
            'password' => $request->string('password')->toString(),
        ]);
        $user->forceFill(['remember_token' => Str::random(60)])->save();

        DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();

        $request->session()->regenerate();
        ActivityLogger::record('password', 'password', 'غيّر '.$user->name.' كلمة المرور');

        return redirect()->route('password.edit')->with('success', 'تم تغيير كلمة المرور.');
    }

    public function startTwoFactor(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        if ($twoFactor->enabled($request->user())) {
            return back()->with('error', 'رمز التطبيق مفعّل مسبقًا.');
        }

        $request->session()->put('two_factor.setup_secret', $twoFactor->makeSecret());
        $request->session()->forget('two_factor.recovery_codes');

        return back();
    }

    public function cancelTwoFactor(Request $request): RedirectResponse
    {
        $request->session()->forget('two_factor.setup_secret');

        return back();
    }

    public function confirmTwoFactor(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ]);

        $secret = $request->session()->get('two_factor.setup_secret');
        if (! is_string($secret) || ! $twoFactor->verify($secret, $request->string('code')->toString())) {
            throw ValidationException::withMessages([
                'code' => 'الرمز غير صحيح. تأكد من الوقت على الهاتف.',
            ]);
        }

        $codes = $twoFactor->confirm($request->user(), $secret);
        $request->session()->forget('two_factor.setup_secret');
        $request->session()->flash('two_factor.recovery_codes', $codes);
        ActivityLogger::record('password', 'two_factor', 'فعّل '.$request->user()->name.' رمز التطبيق');

        return back()->with('success', 'تم تفعيل رمز التطبيق. احفظ رموز الاسترداد في مكان آمن.');
    }

    public function disableTwoFactor(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $this->assertCurrentPassword($request);
        $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ]);

        $user = $request->user();
        if (! $twoFactor->enabled($user)) {
            return back();
        }

        $secret = $twoFactor->decryptSecret($user);
        $code = $request->string('code')->toString();
        $ok = $secret !== null && $twoFactor->verify($secret, $code);
        if (! $ok) {
            $ok = $twoFactor->consumeRecoveryCode($user, $code);
        }
        if (! $ok) {
            throw ValidationException::withMessages([
                'code' => 'الرمز غير صحيح.',
            ]);
        }

        $twoFactor->disable($user);
        $request->session()->forget(['two_factor.setup_secret', 'two_factor.recovery_codes']);
        ActivityLogger::record('password', 'two_factor', 'أوقف '.$user->name.' رمز التطبيق');

        return back()->with('success', 'تم إيقاف رمز التطبيق.');
    }

    private function assertCurrentPassword(Request $request): void
    {
        $request->validate([
            'current_password' => ['required', 'string'],
        ]);

        if (! Hash::check($request->string('current_password')->toString(), $request->user()->password)) {
            throw ValidationException::withMessages([
                'current_password' => 'كلمة المرور الحالية غير صحيحة.',
            ]);
        }
    }
}
