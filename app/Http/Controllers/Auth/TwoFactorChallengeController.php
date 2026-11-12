<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TwoFactorChallengeController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if (! $this->pendingUser($request)) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/TwoFactor');
    }

    public function store(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $user = $this->pendingUser($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ]);

        $key = 'two-factor:'.$user->id.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 8)) {
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'code' => "تجاوزت عدد المحاولات. أعد المحاولة بعد {$seconds} ثانية.",
            ]);
        }

        $code = $request->string('code')->toString();
        $secret = $twoFactor->decryptSecret($user);
        $ok = $secret !== null && $twoFactor->verify($secret, $code);
        if (! $ok) {
            $ok = $twoFactor->consumeRecoveryCode($user, $code);
        }

        if (! $ok) {
            RateLimiter::hit($key, 900);

            throw ValidationException::withMessages([
                'code' => 'الرمز غير صحيح.',
            ]);
        }

        RateLimiter::clear($key);
        $remember = (bool) $request->session()->pull('login.remember');
        $username = (string) $request->session()->pull('login.username', $user->username);
        $request->session()->forget('login.two_factor_id');

        Auth::login($user, false);
        $request->session()->regenerate();

        if ($remember) {
            Cookie::queue(cookie('remembered_username', $username, 60 * 24 * 400));
        }

        ActivityLogger::record(
            'login',
            'login',
            'دخل '.$user->name.' ('.$user->username.') إلى النظام برمز التطبيق',
        );

        return redirect()->intended($user->homePath());
    }

    private function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get('login.two_factor_id');
        if (! is_numeric($id)) {
            return null;
        }

        $user = User::query()->find((int) $id);

        return $user && app(TwoFactorService::class)->enabled($user) ? $user : null;
    }
}
