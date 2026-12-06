<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Auth;
use Laragear\WebAuthn\Http\Requests\AssertedRequest;
use Laragear\WebAuthn\Http\Requests\AssertionRequest;
use Laragear\WebAuthn\Http\Requests\AttestationRequest;
use Laragear\WebAuthn\Http\Requests\AttestedRequest;

/**
 * Passkeys (roadmap v3, J4): sign in with a fingerprint, face or phone instead of a password.
 * The challenge lives in the session. A passkey proves two things at once (the device and the
 * person's fingerprint, face or PIN), so a passkey sign-in counts as two-step sign-in.
 */
class PasskeyController extends Controller
{
    /** Options for the sign-in prompt. No email asked: the browser offers the passkeys it holds. */
    public function loginOptions(AssertionRequest $request): Responsable
    {
        return $request->secureLogin()->toVerify();
    }

    public function login(AssertedRequest $request): JsonResponse
    {
        $key = 'passkey-login:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return response()->json(['message' => 'Too many attempts. Try again in a minute.'], 429);
        }

        $user = $request->login(remember: false);
        if (! $user) {
            RateLimiter::hit($key, 60);

            return response()->json(['message' => 'That passkey did not work. Try again, or use your password.'], 422);
        }
        RateLimiter::clear($key);
        if ($user->isDisabled()) {
            Auth::logout();

            return response()->json(['message' => 'This login is switched off. Ask an organiser if you need it back.'], 422);
        }

        $request->session()->forget('login.two_factor');
        $request->session()->put('auth.strong', true);
        $request->session()->put('auth.password_confirmed_at', now()->getTimestamp());
        Audit::record('auth.passkey', $user);

        return response()->json(['redirect' => redirect()->intended(route($user->homeRoute()))->getTargetUrl()]);
    }

    /** Options for adding a passkey to the signed-in account. */
    public function createOptions(AttestationRequest $request): Responsable
    {
        return $request->secureRegistration()->userless()->toCreate();
    }

    public function store(AttestedRequest $request): JsonResponse
    {
        $request->validate(['alias' => ['nullable', 'string', 'max:60']]);
        $alias = trim((string) $request->input('alias')) ?: 'Passkey';
        $request->save(['alias' => $alias]);
        // The person just used the passkey, so this session counts as two-step from now on.
        $request->session()->put('auth.strong', true);
        Audit::record('account.passkey', $request->user(), ['change' => 'added', 'name' => $alias]);

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, string $id): RedirectResponse
    {
        $credential = $request->user()->webAuthnCredentials()->whereKey($id)->firstOrFail();
        $alias = $credential->alias;
        $credential->delete();
        if (! $request->user()->hasPasskey() && ! $request->user()->hasTwoFactor()) {
            $request->session()->forget('auth.strong');
        }
        Audit::record('account.passkey', $request->user(), ['change' => 'removed', 'name' => $alias]);

        return back()->with('success', 'Passkey removed.');
    }
}
