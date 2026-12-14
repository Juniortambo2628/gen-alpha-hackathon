<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every staff login uses two-step sign-in before the dashboard opens (roadmap v3, J3). The second step is an
 * authenticator app, a code by email, or a passkey (DECISIONS 110). A session counts once it has passed one of them
 * (`auth.strong`); a login with an app always passed its challenge at sign-in.
 */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->needsTwoFactor() || $user->hasTwoFactor() || $request->session()->get('auth.strong')) {
            return $next($request);
        }
        if ($user->secondSteps()) {
            return redirect()->route('account')->with('error', 'Sign out and sign in again to open the dashboard: we will email you a code, or you can use your passkey.');
        }

        return redirect()->route('account')->with('error', 'Set up two-step sign-in to open the dashboard: add a passkey, or use an authenticator app.');
    }
}
