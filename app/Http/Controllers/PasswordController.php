<?php

namespace App\Http\Controllers;

use App\Http\Requests\PasswordRequest;
use App\Services\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class PasswordController extends Controller
{
    public function edit(): Response
    {
        return Inertia::render('Password/Edit');
    }

    public function update(PasswordRequest $request): RedirectResponse
    {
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

        return redirect($user->homePath())->with('success', 'تم تغيير كلمة المرور.');
    }
}
