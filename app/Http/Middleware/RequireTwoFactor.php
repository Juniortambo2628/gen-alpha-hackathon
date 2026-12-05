<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Organisers and the Safeguarding Lead set up two-step sign-in before the dashboard opens (roadmap v3, J3). */
class RequireTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->needsTwoFactor() || $user->hasTwoFactor()) {
            return $next($request);
        }
        // A passkey counts as two-step (roadmap v3, J4), but only for a session that signed in with it.
        if ($user->hasPasskey()) {
            if ($request->session()->get('auth.strong')) {
                return $next($request);
            }

            return redirect()->route('account')->with('error', 'Sign out and sign in again with your passkey to open the dashboard, or add an authenticator app.');
        }

        return redirect()->route('account')->with('error', 'Set up two-step sign-in to open the dashboard: add a passkey, or use an authenticator app.');
    }
}
