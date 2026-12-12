<?php

namespace App\Http\Controllers;

use App\Http\Middleware\EnsureTeamDevice;
use App\Models\TeamDevice;
use App\Models\User;
use App\Services\TwoFactor;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

class AuthController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Auth/Login', ['google' => self::googleOn()]);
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

        return $this->afterFirstFactor($request, $request->user(), $request->boolean('remember'), passwordGiven: true);
    }

    /**
     * After the password or Google: two-step sign-in (roadmap v3, J3) if the login has it, so neither
     * alone signs in; the app's code must follow.
     */
    private function afterFirstFactor(Request $request, User $user, bool $remember, bool $passwordGiven): RedirectResponse
    {
        if ($user->isDisabled()) {
            Auth::logout();
            throw ValidationException::withMessages(['email' => 'This login is switched off. Ask an organiser if you need it back.']);
        }
        if ($user->hasTwoFactor()) {
            Auth::logout();
            $request->session()->regenerate();
            $request->session()->put('login.two_factor', ['id' => $user->id, 'remember' => $remember, 'password' => $passwordGiven, 'until' => now()->getTimestamp() + 300]);

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($user, $remember);
        $request->session()->regenerate();
        if ($passwordGiven) {
            $request->session()->put('auth.password_confirmed_at', now()->getTimestamp());
        }

        return redirect()->intended(route($user->homeRoute()));
    }

    public static function googleOn(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }

    /** Google sign-in for invited staff only (roadmap v3, J5): the Google email must already be a staff login. */
    public function google(): \Symfony\Component\HttpFoundation\RedirectResponse
    {
        abort_unless(self::googleOn(), 404);

        return Socialite::driver('google')->scopes(['openid', 'email'])->with(['prompt' => 'select_account'])->redirect();
    }

    public function googleCallback(Request $request): RedirectResponse
    {
        abort_unless(self::googleOn(), 404);
        try {
            $google = Socialite::driver('google')->user();
        } catch (\Throwable $e) {
            // The reason goes to the server log (storage/logs) so it can be fixed; never the token or the code.
            Log::warning('Google sign-in failed', ['error' => class_basename($e), 'message' => mb_substr($e->getMessage(), 0, 300)]);
            $why = $e instanceof InvalidStateException
                ? 'Google sign-in took too long, or was started in another tab. Try again from this page.'
                : 'Google sign-in did not finish. Try again, or use your password.';

            return redirect()->route('login')->withErrors(['google' => $why]);
        }
        $verified = (bool) ($google->user['email_verified'] ?? $google->user['verified_email'] ?? false);
        $user = $verified && $google->getEmail() ? User::query()->where('email', strtolower($google->getEmail()))->first() : null;
        if (! $user) {
            Log::info('Google sign-in refused: the Google email is not a staff login', ['verified' => $verified]);

            return redirect()->route('login')->withErrors(['google' => 'That Google account is not on the staff list. Ask an organiser to add that email as a staff login, or use your password.']);
        }
        // Google has checked the address, so it counts as the email check (roadmap v3, J3).
        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }
        Audit::record('auth.google', null, ['role' => $user->role]);

        return $this->afterFirstFactor($request, $user, true, passwordGiven: false);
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
        $request->session()->put('auth.strong', true);
        if ($pending['password'] ?? true) {
            $request->session()->put('auth.password_confirmed_at', now()->getTimestamp());
        }

        return redirect()->intended(route($user->homeRoute()));
    }

    public function destroy(Request $request): RedirectResponse
    {
        // A mentor's team screen in this browser ends with the sign-out (DECISIONS 99).
        $device = TeamDevice::findByToken($request->session()->get(EnsureTeamDevice::SESSION_KEY));
        if ($device?->user_id) {
            $device->delete();
        }
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
