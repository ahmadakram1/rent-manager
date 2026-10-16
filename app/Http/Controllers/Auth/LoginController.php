<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function create(Request $request): Response
    {
        $saved = $request->cookie('remembered_username');
        $saved = is_string($saved) ? trim($saved) : '';
        if ($saved === '' || mb_strlen($saved) > 50) {
            $saved = '';
        }

        return Inertia::render('Auth/Login', [
            'remembered_username' => $saved,
        ]);
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $usernameKey = 'login:'.mb_strtolower($request->string('username')->toString()).'|'.$request->ip();
        $ipKey = 'login-ip:'.$request->ip();

        if (RateLimiter::tooManyAttempts($usernameKey, 5) || RateLimiter::tooManyAttempts($ipKey, 20)) {
            $seconds = max(RateLimiter::availableIn($usernameKey), RateLimiter::availableIn($ipKey));

            throw ValidationException::withMessages([
                'username' => "تجاوزت عدد المحاولات. أعد المحاولة بعد {$seconds} ثانية.",
            ]);
        }

        if (! Auth::attempt($request->only('username', 'password'), false)) {
            RateLimiter::hit($usernameKey, 900);
            RateLimiter::hit($ipKey, 900);

            throw ValidationException::withMessages([
                'username' => 'بيانات الدخول غير صحيحة.',
            ]);
        }

        RateLimiter::clear($usernameKey);
        RateLimiter::clear($ipKey);
        $request->session()->regenerate();
        $this->rememberUsername($request);

        $user = $request->user();
        ActivityLogger::record(
            'login',
            'login',
            'دخل '.$user->name.' ('.$user->username.') إلى النظام',
        );

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function rememberUsername(Request $request): void
    {
        if ($request->boolean('remember')) {
            Cookie::queue(cookie('remembered_username', $request->string('username')->toString(), 60 * 24 * 400));

            return;
        }

        Cookie::queue(Cookie::forget('remembered_username'));
    }
}
