<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = 'login:'.strtolower($credentials['email']).'|'.$request->ip();
        // Across all addresses: 20 wrong passwords for one login locks it for 15 minutes (roadmap v3, J2).
        $account = 'login-account:'.strtolower($credentials['email']);
        if (RateLimiter::tooManyAttempts($key, 6)) {
            throw ValidationException::withMessages(['email' => 'Too many attempts. Try again in a minute.']);
        }
        if (RateLimiter::tooManyAttempts($account, 20)) {
            throw ValidationException::withMessages(['email' => 'This login is locked for 15 minutes after too many wrong passwords.']);
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            RateLimiter::hit($account, 900);
            throw ValidationException::withMessages(['email' => 'That email and password do not match.']);
        }

        RateLimiter::clear($key);
        RateLimiter::clear($account);
        $user = $request->user();

        // Two-step sign-in (roadmap v3, J3): the password alone does not sign in; the app's code must follow.
        if ($user->hasTwoFactor()) {
            Auth::logout();
            $request->session()->regenerate();
            $request->session()->put('login.two_factor', ['id' => $user->id, 'remember' => $request->boolean('remember'), 'until' => now()->getTimestamp() + 300]);

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->regenerate();
        $request->session()->put('auth.password_confirmed_at', time());

        return redirect()->intended(route($user->homeRoute()));
    }

    public function challenge(Request $request): Response|RedirectResponse
    {
        $pending = $request->session()->get('login.two_factor');
        if (! $pending || $pending['until'] < now()->getTimestamp()) {
            return redirect()->route('login');
        }

        return Inertia::render('Auth/TwoFactorChallenge');
    }

    public function challengeStore(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:20']]);
        $pending = $request->session()->get('login.two_factor');
        if (! $pending || $pending['until'] < now()->getTimestamp()) {
            return redirect()->route('login')->withErrors(['email' => 'That took too long. Sign in again.']);
        }
        $key = 'two-factor:'.$pending['id'];
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['code' => 'Too many attempts. Try again in a minute.']);
        }
        $user = User::find($pending['id']);
        if (! $user || ! $twoFactor->verify($user, (string) $request->input('code'))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['code' => 'That code is not right. Use the newest code in your app, or a recovery code.']);
        }
        RateLimiter::clear($key);

        $request->session()->forget('login.two_factor');
        Auth::login($user, $pending['remember']);
        $request->session()->regenerate();
        $request->session()->put('auth.password_confirmed_at', time());

        return redirect()->intended(route($user->homeRoute()));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
