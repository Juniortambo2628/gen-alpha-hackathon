<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Audit;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Http\Requests\PasskeyRegistrationRequest;
use Laravel\Passkeys\Http\Requests\PasskeyVerificationRequest;
use Laravel\Passkeys\Support\WebAuthn;
use Throwable;

/**
 * Passkeys (roadmap v3, J4; DECISIONS 138): sign in with a fingerprint, face or phone instead of a password.
 * laravel/passkeys does the checking. The kit's own controller is not used: it hands out API tokens, and the staff
 * pages use a session. The challenge lives in that session, and works once. A passkey proves two things at once (the
 * device and the person's fingerprint, face or PIN), so a passkey sign-in counts as two-step sign-in.
 */
class PasskeyController extends Controller
{
    private const FAILED = 'That passkey did not work. Try again, or use your password.';

    /** Options for the sign-in prompt. No email asked: the browser offers the passkeys it holds. */
    public function loginOptions(Request $request, GenerateVerificationOptions $generate): JsonResponse
    {
        $options = $generate();
        $request->session()->put('passkey.verification_options', WebAuthn::toJson($options));

        return response()->json(WebAuthn::toBrowserArray($options));
    }

    public function login(PasskeyVerificationRequest $request, VerifyPasskey $verify): JsonResponse
    {
        $key = 'passkey-login:'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return response()->json(['message' => 'Too many attempts. Try again in a minute.'], 429);
        }

        try {
            $user = $this->checked(fn () => $verify($request->credential(), $request->verificationOptions())->user, self::FAILED);
        } catch (ValidationException) {
            RateLimiter::hit($key, 60);

            return response()->json(['message' => self::FAILED], 422);
        }
        RateLimiter::clear($key);
        /** @var User $user */
        if ($user->isDisabled()) {
            return response()->json(['message' => 'This login is switched off. Ask an organiser if you need it back.'], 422);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->forget('login.two_factor');
        $request->session()->put('auth.strong', true);
        $request->session()->put('auth.password_confirmed_at', now()->getTimestamp());
        Audit::record('auth.passkey', $user);

        return response()->json(['redirect' => redirect()->intended(route($user->homeRoute()))->getTargetUrl()]);
    }

    /** Options for adding a passkey to the signed-in account. */
    public function createOptions(Request $request, GenerateRegistrationOptions $generate): JsonResponse
    {
        $options = $generate($request->user());
        $request->session()->put('passkey.registration_options', WebAuthn::toJson($options));

        return response()->json(WebAuthn::toBrowserArray($options));
    }

    public function store(PasskeyRegistrationRequest $request, StorePasskey $store): JsonResponse
    {
        $name = $request->string('name')->toString();
        $this->checked(fn () => $store($request->user(), $name, $request->credential(), $request->registrationOptions()),
            'The passkey could not be saved. Try again.');
        // The person just used the passkey, so this session counts as two-step from now on.
        $request->session()->put('auth.strong', true);
        Audit::record('account.passkey', $request->user(), ['change' => 'added', 'name' => $name]);

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $passkey = $request->user()->passkeys()->findOrFail($id);
        $passkey->delete();
        if (! $request->user()->hasPasskey() && ! $request->user()->hasTwoFactor()) {
            $request->session()->forget('auth.strong');
        }
        Audit::record('account.passkey', $request->user(), ['change' => 'removed', 'name' => $passkey->name]);

        return back()->with('success', 'Passkey removed.');
    }

    /** Anything the package did not expect (an odd key, a database error): words for the person, the cause for the log. */
    private function checked(Closure $step, string $message): mixed
    {
        try {
            return $step();
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['credential' => $message]);
        }
    }
}
