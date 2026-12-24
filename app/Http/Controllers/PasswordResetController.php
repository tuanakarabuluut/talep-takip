<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot');
    }

    public function email(Request $request): RedirectResponse
    {
        $email = $request->validate(['email' => ['required', 'email']])['email'];
        Password::sendResetLink(['email' => $email, 'is_active' => true]);

        // Hesap olsa da olmasa da aynı yanıt verilir. Böylece kimin kayıtlı olduğu öğrenilemez.
        return back()->with('status', 'Bu adresle kayıtlı bir hesap varsa şifre bağlantısı gönderildi.');
    }

    public function edit(Request $request, string $token): View
    {
        return view('auth.reset', ['token' => $token, 'email' => $request->query('email', '')]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::reset([...$data, 'is_active' => true], function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', 'Şifren kaydedildi. Giriş yapabilirsin.')
            : back()->withInput(['email' => $data['email']])->withErrors(['email' => 'Bağlantının süresi dolmuş veya adres hatalı. Yeni bağlantı iste.']);
    }
}
