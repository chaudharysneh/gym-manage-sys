<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AccountController extends Controller
{
    public function loginForm() { return view('auth', ['mode' => 'login']); }
    public function forgotForm() { return view('auth', ['mode' => 'forgot']); }
    public function resetForm(Request $request, string $token) { return view('auth', ['mode' => 'reset', 'token' => $token]); }

    public function login(Request $request)
    {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        if (!Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'The email or password is incorrect.'])->onlyInput('email');
        }
        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function forgot(Request $request)
    {
        $request->validate(['email' => 'required|email']);
        Password::sendResetLink($request->only('email'));

        return back()->with('status', 'If the account exists, a reset link will be sent.');
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email', 'token' => 'required',
            'password' => ['required', 'confirmed', PasswordRule::min(12)],
        ]);
        $status = Password::reset($data, function ($user, $password) {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => Str::random(60)])->save();
            event(new \Illuminate\Auth\Events\PasswordReset($user));
        });
        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', __($status))
            : back()->withErrors(['email' => __($status)]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:255|unique:users,email,'.$user->id,
            'current_password' => 'required|current_password',
            'password' => ['nullable', 'confirmed', PasswordRule::min(12)],
        ]);
        $user->update(collect($data)->only(['name', 'email'])->all());
        if (!empty($data['password'])) {
            Auth::logoutOtherDevices($data['current_password']);
            $user->forceFill(['password' => Hash::make($data['password']), 'remember_token' => Str::random(60)])->save();
        }
        $request->session()->regenerate();

        return back()->with('status', 'Account updated.');
    }
}
