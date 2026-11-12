<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if (is_numeric($request->session()->get('login.two_factor_id'))) {
            return redirect()->route('two-factor.login');
        }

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

        $username = $request->string('username')->toString();
        $user = User::query()
            ->whereRaw('lower(username) = ?', [mb_strtolower($username)])
            ->first();
        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            RateLimiter::hit($usernameKey, 900);
            RateLimiter::hit($ipKey, 900);

            throw ValidationException::withMessages([
                'username' => 'بيانات الدخول غير صحيحة.',
            ]);
        }

        RateLimiter::clear($usernameKey);
        RateLimiter::clear($ipKey);

        if (app(TwoFactorService::class)->enabled($user)) {
            $request->session()->put('login.two_factor_id', $user->id);
            $request->session()->put('login.remember', $request->boolean('remember'));
            $request->session()->put('login.username', $username);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user, false);
        $request->session()->regenerate();
        $this->rememberUsername($request);

        ActivityLogger::record(
            'login',
            'login',
            'دخل '.$user->name.' ('.$user->username.') إلى النظام',
        );

        return redirect()->intended($user->homePath());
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
